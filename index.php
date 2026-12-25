<?php
declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';

try {
    init_database();
    check_csrf();
} catch (Throwable $e) {
    http_response_code(500);
    echo '<h1>No se pudo iniciar la aplicacion</h1><p>Revisa la conexion MySQL y las variables MYSQL_HOST, MYSQL_DATABASE, MYSQL_USER y MYSQL_PASSWORD.</p><pre>' . e($e->getMessage()) . '</pre>';
    exit;
}

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';
// Las paginas cambian con cada subida y con la sesion: que el navegador pregunte siempre
// al servidor en vez de enseñar una copia guardada (el CSS y el JS llevan ?v= y si se guardan).
header('Cache-Control: no-cache, must-revalidate');
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'POST') {
    handle_post($path);
}

$config = site_config();
$user = current_user();
if (!is_admin($user) && (bool)$config['mantenimiento_activo'] && !in_array($path, ['/login', '/logout', '/mantenimiento'], true)) {
    render_layout('Mantenimiento', 'mantenimiento', fn() => maintenance_page($config));
    exit;
}

match_route($path);

function match_route(string $path): void
{
    if ($path === '/faq') {
        // Las preguntas frecuentes ahora estan dentro de Presentacion
        header('Location: /presentacion#preguntas', true, 301);
        exit;
    }
    $public = ['/' => 'index', '/index' => 'index', '/fases' => 'fases', '/fase0' => 'fase0', '/fase1' => 'fase1', '/fase2' => 'fase2', '/fase3' => 'fase3', '/fase4' => 'fase4', '/fase5' => 'fase5', '/fase6' => 'fase6', '/fase7' => 'fase7', '/fase8' => 'fase8', '/fase9' => 'fase9', '/recursos' => 'recursos', '/consejos' => 'consejos', '/buscar' => 'buscar', '/presentacion' => 'presentacion', '/contacto' => 'contacto', '/privacidad' => 'privacidad', '/cookies' => 'cookies', '/login' => 'login', '/registro' => 'registro', '/recuperar' => 'recuperar', '/restablecer' => 'restablecer', '/confirmar-email' => 'confirmar-email', '/pendiente' => 'pendiente', '/sin-acceso' => 'sin-acceso', '/mantenimiento' => 'mantenimiento'];
    $loggedOnly = ['/perfil' => 'perfil'];

    if ($path === '/historia') {
        // Borrador oculto: solo el admin la ve hasta que se publique (app/historia.php)
        if (!story_visible()) {
            not_found_page();
            return;
        }
        render_page('historia');
        return;
    }
    if ($path === '/recursos' && !recovery_data()['recursos']) {
        // Sin documentos la pagina no aparece en el menu: no se deja una pagina vacia
        redirect_to('/fases');
    }
    if (isset($public[$path])) {
        render_page($public[$path]);
        return;
    }
    if (isset($loggedOnly[$path])) {
        require_login();
        render_page($loggedOnly[$path]);
        return;
    }
    if (str_starts_with($path, '/admin')) {
        require_admin();
        render_admin($path);
        return;
    }

    not_found_page();
}

function not_found_page(): void
{
    http_response_code(404);
    render_layout('Página no encontrada', '', fn() => status_page('Página no encontrada', 'La página solicitada no existe o se ha movido.', [['/index', 'Volver al inicio'], ['javascript:history.back()', 'Volver atrás']]));
}

function handle_post(string $path): void
{
    if ($path === '/progreso') {
        progress_api();
    }

    if ($path === '/login') {
        if (too_many_login_attempts()) {
            redirect_to('/login?blocked=1');
        }
        $email = post_value('username');
        $password = (string)($_POST['password'] ?? '');
        $stmt = db()->prepare('SELECT * FROM usuarios WHERE LOWER(email) = LOWER(?)');
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if ($user && password_verify($password, $user['password'])) {
            reset_login_attempts();
            $_SESSION['user_id'] = $user['id'];
            db()->prepare('UPDATE usuarios SET ultimo_login_en=? WHERE id=?')->execute([madrid_now(), $user['id']]);
            redirect_to($user['role'] === 'ADMIN' && (bool)$user['acceso_concedido'] ? '/admin' : '/fases');
        }
        register_failed_login();
        redirect_to('/login?error=1');
    }

    if ($path === '/logout') {
        session_destroy();
        redirect_to('/login?logout=1');
    }

    if ($path === '/registro') {
        register_user();
    }

    if ($path === '/recuperar') {
        request_password_reset();
    }

    if ($path === '/restablecer') {
        reset_password();
    }

    if ($path === '/confirmar-email') {
        resend_confirmation_email();
    }

    if ($path === '/mensajes') {
        save_message();
    }

    if ($path === '/perfil') {
        save_profile();
    }

    if (str_starts_with($path, '/admin')) {
        handle_admin_post($path);
    }

    redirect_to('/index');
}

function register_user(): void
{
    $nombre = post_value('nombre');
    $apellidos = post_value('apellidos');
    $email = post_value('email');
    $password = (string)($_POST['password'] ?? '');
    if (strlen($nombre) < 2 || strlen($apellidos) < 2) {
        flash('error', 'Nombre y apellidos deben tener al menos 2 caracteres.');
        redirect_to('/registro');
    }
    if (!valid_email($email)) {
        flash('error', 'Escribe un email válido.');
        redirect_to('/registro');
    }
    if (!strong_password($password)) {
        flash('error', 'La contraseña debe tener al menos 8 caracteres e incluir letras y números.');
        redirect_to('/registro');
    }
    $exists = db()->prepare('SELECT id FROM usuarios WHERE LOWER(email) = LOWER(?)');
    $exists->execute([$email]);
    if ($exists->fetch()) {
        flash('error', 'Ya existe un usuario con ese email.');
        redirect_to('/registro');
    }
    $emailToken = bin2hex(random_bytes(32));
    $stmt = db()->prepare('INSERT INTO usuarios (nombre, apellidos, email, telefono, observaciones, password, acceso_concedido, role, creado_en, email_token, email_verificado) VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?, ?, 1)');
    $stmt->execute([$nombre, $apellidos, $email, null_or_text(post_value('telefono')), null_or_text(post_value('observaciones')), password_hash($password, PASSWORD_DEFAULT), 'USER', madrid_now(), $emailToken]);
    $_SESSION['user_id'] = (int)db()->lastInsertId();
    $confirmLink = base_url() . '/confirmar-email?token=' . rawurlencode($emailToken);
    send_app_email($email, 'Cuenta creada - ' . APP_NAME, "Hola {$nombre},\n\nTu cuenta se ha creado correctamente. A partir de ahora, los ejercicios que marques como hechos se guardan en tu cuenta y los verás en cualquier dispositivo.\n\nPuedes confirmar tu email aquí:\n{$confirmLink}\n\n" . base_url() . "/fases");
    send_app_email(admin_notification_email(), 'Nuevo usuario registrado', "Nuevo usuario:\n\n{$nombre} {$apellidos}\n{$email}\n\nPuedes verlo desde el panel de administración.");
    flash('success', 'Cuenta creada. Los ejercicios que marques como hechos se guardan ahora en tu cuenta.');
    redirect_to('/fases');
}

function confirm_email(): void
{
    $token = trim((string)($_GET['token'] ?? ''));
    if ($token === '') {
        flash('error', 'El enlace de confirmación no es válido.');
        redirect_to('/login');
    }
    $stmt = db()->prepare('SELECT id FROM usuarios WHERE email_token=?');
    $stmt->execute([$token]);
    $user = $stmt->fetch();
    if (!$user) {
        flash('error', 'Este enlace ya se usó o no es válido.');
        redirect_to('/login');
    }
    db()->prepare('UPDATE usuarios SET email_verificado=1, email_token=NULL, actualizado_en=? WHERE id=?')->execute([madrid_now(), $user['id']]);
    flash('success', 'Email confirmado correctamente.');
    redirect_to('/login');
}

function resend_confirmation_email(): void
{
    $user = require_login();
    if (!empty($user['email_verificado'])) {
        flash('success', 'Tu email ya esta confirmado.');
        redirect_to('/perfil');
    }
    $token = $user['email_token'] ?: bin2hex(random_bytes(32));
    db()->prepare('UPDATE usuarios SET email_token=? WHERE id=?')->execute([$token, $user['id']]);
    $link = base_url() . '/confirmar-email?token=' . rawurlencode($token);
    send_app_email($user['email'], 'Confirma tu email - ' . APP_NAME, "Hola " . $user['nombre'] . ",\n\nConfirma tu email desde este enlace:\n{$link}");
    flash('success', 'Te hemos enviado otro enlace de confirmación.');
    redirect_to('/perfil');
}

function request_password_reset(): void
{
    $email = post_value('email');
    $sent = false;
    if (valid_email($email)) {
        $stmt = db()->prepare('SELECT id, nombre FROM usuarios WHERE LOWER(email) = LOWER(?)');
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if ($user) {
            $token = bin2hex(random_bytes(32));
            $expires = date('Y-m-d H:i:s', time() + 3600);
            db()->prepare('UPDATE usuarios SET reset_token=?, reset_expira_en=? WHERE id=?')->execute([$token, $expires, $user['id']]);
            $link = base_url() . '/restablecer?token=' . rawurlencode($token);
            $sent = send_app_email($email, 'Restablecer contraseña - ' . APP_NAME, "Hola " . $user['nombre'] . ",\n\nPuedes restablecer tu contraseña desde este enlace:\n{$link}\n\nEl enlace caduca en 1 hora.");
            if (!$sent) {
                create_internal_admin_message('Solicitud de nueva contraseña', $email, 'El usuario ha pedido recuperar la contraseña, pero InfinityFree no ha enviado el email. Cambia la contraseña manualmente desde Admin > Usuarios y avisa al usuario por el canal de contacto.');
            }
        }
    }
    if ($sent) {
        flash('success', 'Si el email existe, te hemos enviado instrucciones para restablecer la contraseña.');
    } else {
        flash('error', 'El hosting no ha enviado el email. Si tu cuenta existe, se ha avisado a administración para cambiar la contraseña manualmente.');
    }
    redirect_to('/recuperar');
}

function reset_password(): void
{
    $token = trim((string)($_POST['token'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    if (strlen($password) < 8) {
        flash('error', 'La nueva contraseña debe tener al menos 8 caracteres.');
        redirect_to('/restablecer?token=' . rawurlencode($token));
    }
    $stmt = db()->prepare('SELECT id FROM usuarios WHERE reset_token=? AND reset_expira_en >= ?');
    $stmt->execute([$token, madrid_now()]);
    $user = $stmt->fetch();
    if (!$user) {
        flash('error', 'El enlace no es válido o ha caducado.');
        redirect_to('/recuperar');
    }
    db()->prepare('UPDATE usuarios SET password=?, reset_token=NULL, reset_expira_en=NULL, actualizado_en=? WHERE id=?')->execute([password_hash($password, PASSWORD_DEFAULT), madrid_now(), $user['id']]);
    flash('success', 'Contraseña actualizada. Ya puedes iniciar sesión.');
    redirect_to('/login');
}

function save_message(): void
{
    $user = current_user();
    $approvedUser = $user && (bool)$user['acceso_concedido'];
    if (!$user) {
        flash('mensajeError', 'Inicia sesión o regístrate para enviar un mensaje.');
        redirect_to('/login');
    }
    $origin = $_SERVER['HTTP_REFERER'] ?? '/index';
    $target = parse_url($origin, PHP_URL_PATH) ?: '/index';
    if (post_value('website') !== '') {
        flash('mensajeEnviado', 'Mensaje enviado correctamente.');
        redirect_to($target);
    }
    if (!empty($_SESSION['ultimo_mensaje']) && time() - (int)$_SESSION['ultimo_mensaje'] < 30) {
        flash('mensajeError', 'Espera unos segundos antes de enviar otro mensaje.');
        redirect_to($target);
    }
    $nombre = trim($user['nombre'] . ' ' . $user['apellidos']);
    $email = $user['email'];
    $mensaje = post_value('message');
    if (strlen($nombre) < 2 || strlen($nombre) > 120 || !valid_email($email) || strlen($email) > 180 || strlen($mensaje) < 10 || strlen($mensaje) > 2000) {
        flash('mensajeError', 'Revisa nombre, email y mensaje antes de enviar.');
        redirect_to($target);
    }
    $stmt = db()->prepare('INSERT INTO mensajes (nombre, email, mensaje, creado_en) VALUES (?, ?, ?, ?)');
    $stmt->execute([$nombre, $email, $mensaje, madrid_now()]);
    send_app_email(admin_notification_email(), 'Nuevo mensaje de contacto', "Nuevo mensaje de {$nombre} <{$email}>:\n\n{$mensaje}");
    send_app_email($email, 'Mensaje recibido - ' . APP_NAME, "Hola {$nombre},\n\nHemos recibido tu mensaje. Te responderemos lo antes posible.\n\n---\n{$mensaje}");
    $_SESSION['ultimo_mensaje'] = time();
    flash('mensajeEnviado', 'Mensaje enviado correctamente.');
    redirect_to($target);
}

function save_profile(): void
{
    $user = require_login();
    $nombre = post_value('nombre');
    $apellidos = post_value('apellidos');
    if (strlen($nombre) < 2 || strlen($apellidos) < 2) {
        flash('error', 'Nombre y apellidos deben tener al menos 2 caracteres.');
        redirect_to('/perfil');
    }
    $passwordNueva = (string)($_POST['password_nueva'] ?? '');
    if ($passwordNueva !== '') {
        if (!strong_password($passwordNueva) || !password_verify((string)($_POST['password_actual'] ?? ''), $user['password'])) {
            flash('error', 'Revisa la contraseña actual y usa una nueva de al menos 8 caracteres con letras y números.');
            redirect_to('/perfil');
        }
        $stmt = db()->prepare('UPDATE usuarios SET nombre=?, apellidos=?, telefono=?, password=?, actualizado_en=? WHERE id=?');
        $stmt->execute([$nombre, $apellidos, null_or_text(post_value('telefono')), password_hash($passwordNueva, PASSWORD_DEFAULT), madrid_now(), $user['id']]);
    } else {
        $stmt = db()->prepare('UPDATE usuarios SET nombre=?, apellidos=?, telefono=?, actualizado_en=? WHERE id=?');
        $stmt->execute([$nombre, $apellidos, null_or_text(post_value('telefono')), madrid_now(), $user['id']]);
    }
    flash('success', 'Perfil actualizado correctamente.');
    redirect_to('/perfil');
}

function handle_admin_post(string $path): void
{
    require_admin();
    if (preg_match('#^/admin/usuarios/(\d+)/(conceder|revocar|borrar)$#', $path, $m)) {
        admin_user_action((int)$m[1], $m[2]);
    }
    if (preg_match('#^/admin/usuarios/(\d+)/editar$#', $path, $m)) {
        admin_save_user((int)$m[1]);
    }
    if (preg_match('#^/admin/mensajes/(\d+)/(leido|no-leido|respondido|no-respondido|archivar|restaurar|borrar|prioridad-normal|prioridad-importante|prioridad-urgente)$#', $path, $m)) {
        admin_message_action((int)$m[1], $m[2]);
    }
    if ($path === '/admin/email/probar') {
        admin_send_test_email();
    }
    if ($path === '/admin/configuracion') {
        $stmt = db()->prepare('UPDATE configuracion_web SET email_contacto=?, direccion_contacto=?, whatsapp_contacto=? ORDER BY id LIMIT 1');
        $stmt->execute([post_value('email_contacto'), post_value('direccion_contacto'), post_value('whatsapp_contacto')]);
        admin_log('Actualizar configuración', 'Contacto y ajustes generales');
        flash('success', 'Configuracion actualizada correctamente.');
        redirect_to('/admin/configuracion');
    }
    if ($path === '/admin/mantenimiento/guardar') {
        $message = post_value('mensaje_mantenimiento') ?: 'Estamos haciendo cambios en la web. Vuelve a intentarlo en unos minutos.';
        $stmt = db()->prepare('UPDATE configuracion_web SET mensaje_mantenimiento=? ORDER BY id LIMIT 1');
        $stmt->execute([$message]);
        admin_log('Actualizar mantenimiento', 'Mensaje de mantenimiento');
        flash('success', 'Mensaje de mantenimiento guardado.');
        redirect_to('/admin/mantenimiento');
    }
    if ($path === '/admin/mantenimiento/cambiar') {
        db()->exec('UPDATE configuracion_web SET mantenimiento_activo = IF(mantenimiento_activo = 1, 0, 1) ORDER BY id LIMIT 1');
        admin_log('Cambiar mantenimiento', 'Cambio rápido desde panel');
        flash('success', 'Estado de mantenimiento actualizado.');
        redirect_to('/admin/mantenimiento');
    }
    redirect_to('/admin');
}

function admin_user_action(int $id, string $action): void
{
    $user = find_user($id);
    if (!$user) {
        redirect_to('/admin/usuarios');
    }
    if ($action === 'conceder') {
        db()->prepare('UPDATE usuarios SET acceso_concedido=1, actualizado_en=? WHERE id=?')->execute([madrid_now(), $id]);
        send_app_email($user['email'], 'Cuenta activada - ' . APP_NAME, "Hola " . $user['nombre'] . ",\n\nTu cuenta vuelve a estar activa. Ya puedes iniciar sesión y guardar tu progreso.\n\n" . base_url() . "/login");
        admin_log('Activar cuenta', 'Usuario ID ' . $id);
        flash('success', 'Cuenta activada correctamente.');
    } elseif ($action === 'revocar') {
        if ($user['role'] === 'ADMIN' && count_admins(true) <= 1) {
            flash('error', 'No puedes bloquear al ultimo administrador activo.');
        } else {
            db()->prepare('UPDATE usuarios SET acceso_concedido=0, actualizado_en=? WHERE id=?')->execute([madrid_now(), $id]);
            admin_log('Bloquear cuenta', 'Usuario ID ' . $id);
            flash('success', 'Cuenta bloqueada: puede ver la web, pero ya no guarda progreso en su cuenta.');
        }
    } elseif ($action === 'borrar') {
        if ($user['role'] === 'ADMIN' && count_admins(false) <= 1) {
            flash('error', 'No puedes borrar el ultimo administrador.');
        } else {
            db()->prepare('DELETE FROM progreso WHERE usuario_id=?')->execute([$id]);
            db()->prepare('DELETE FROM usuarios WHERE id=?')->execute([$id]);
            admin_log('Borrar usuario', $user['email']);
            flash('success', 'Usuario borrado correctamente.');
        }
    }
    $returnTo = (string)($_POST['_return'] ?? '/admin/usuarios');
    redirect_to(str_starts_with($returnTo, '/admin/') ? $returnTo : '/admin/usuarios');
}

function admin_save_user(int $id): void
{
    $user = find_user($id);
    if (!$user) {
        redirect_to('/admin/usuarios');
    }
    $nombre = post_value('nombre');
    $apellidos = post_value('apellidos');
    $email = post_value('email');
    $role = in_array($_POST['role'] ?? '', ['ADMIN', 'USER'], true) ? $_POST['role'] : 'USER';
    if (strlen($nombre) < 2 || strlen($apellidos) < 2 || !valid_email($email)) {
        flash('error', 'Revisa nombre, apellidos y email.');
        redirect_to('/admin/usuarios/' . $id . '/editar');
    }
    if ($user['role'] === 'ADMIN' && $role !== 'ADMIN' && count_admins(false) <= 1) {
        flash('error', 'No puedes quitar el rol al ultimo administrador.');
        redirect_to('/admin/usuarios/' . $id . '/editar');
    }
    $password = (string)($_POST['password_nueva'] ?? '');
    if ($password !== '') {
        if (!strong_password($password)) {
            flash('error', 'La nueva contraseña debe tener al menos 8 caracteres e incluir letras y números.');
            redirect_to('/admin/usuarios/' . $id . '/editar');
        }
        $stmt = db()->prepare('UPDATE usuarios SET nombre=?, apellidos=?, email=?, telefono=?, observaciones=?, role=?, acceso_concedido=?, email_verificado=?, password=?, actualizado_en=? WHERE id=?');
        $stmt->execute([$nombre, $apellidos, $email, null_or_text(post_value('telefono')), null_or_text(post_value('observaciones')), $role, isset($_POST['acceso_concedido']) ? 1 : 0, isset($_POST['email_verificado']) ? 1 : 0, password_hash($password, PASSWORD_DEFAULT), madrid_now(), $id]);
    } else {
        $stmt = db()->prepare('UPDATE usuarios SET nombre=?, apellidos=?, email=?, telefono=?, observaciones=?, role=?, acceso_concedido=?, email_verificado=?, actualizado_en=? WHERE id=?');
        $stmt->execute([$nombre, $apellidos, $email, null_or_text(post_value('telefono')), null_or_text(post_value('observaciones')), $role, isset($_POST['acceso_concedido']) ? 1 : 0, isset($_POST['email_verificado']) ? 1 : 0, madrid_now(), $id]);
    }
    admin_log('Editar usuario', $email);
    flash('success', 'Usuario actualizado correctamente.');
    redirect_to('/admin/usuarios');
}

function admin_message_action(int $id, string $action): void
{
    if ($action === 'leido') {
        db()->prepare('UPDATE mensajes SET leido=1 WHERE id=?')->execute([$id]);
        admin_log('Marcar mensaje leido', 'Mensaje ID ' . $id);
    } elseif ($action === 'no-leido') {
        db()->prepare('UPDATE mensajes SET leido=0 WHERE id=?')->execute([$id]);
        admin_log('Marcar mensaje no leido', 'Mensaje ID ' . $id);
    } elseif ($action === 'respondido') {
        db()->prepare('UPDATE mensajes SET leido=1, respondido=1 WHERE id=?')->execute([$id]);
        admin_log('Marcar mensaje respondido', 'Mensaje ID ' . $id);
    } elseif ($action === 'no-respondido') {
        db()->prepare('UPDATE mensajes SET respondido=0 WHERE id=?')->execute([$id]);
        admin_log('Quitar mensaje respondido', 'Mensaje ID ' . $id);
    } elseif ($action === 'archivar') {
        db()->prepare('UPDATE mensajes SET archivado=1 WHERE id=?')->execute([$id]);
        admin_log('Archivar mensaje', 'Mensaje ID ' . $id);
    } elseif ($action === 'restaurar') {
        db()->prepare('UPDATE mensajes SET archivado=0 WHERE id=?')->execute([$id]);
        admin_log('Restaurar mensaje', 'Mensaje ID ' . $id);
    } elseif (str_starts_with($action, 'prioridad-')) {
        $priority = str_replace('prioridad-', '', $action);
        if (!in_array($priority, ['normal', 'importante', 'urgente'], true)) {
            $priority = 'normal';
        }
        db()->prepare('UPDATE mensajes SET prioridad=? WHERE id=?')->execute([$priority, $id]);
        admin_log('Cambiar prioridad mensaje', 'Mensaje ID ' . $id . ' prioridad ' . $priority);
    } else {
        db()->prepare('DELETE FROM mensajes WHERE id=?')->execute([$id]);
        admin_log('Borrar mensaje', 'Mensaje ID ' . $id);
    }
    $returnTo = (string)($_POST['_return'] ?? '/admin/mensajes');
    redirect_to(str_starts_with($returnTo, '/admin/mensajes') ? $returnTo : '/admin/mensajes');
}

function admin_send_test_email(): void
{
    $to = post_value('email_prueba') ?: admin_notification_email();
    if (!valid_email($to)) {
        flash('error', 'Escribe un email válido para la prueba.');
        redirect_to('/admin/email');
    }
    $ok = send_app_email($to, 'Prueba de email - ' . APP_NAME, "Si recibes este correo, Brevo esta funcionando correctamente.\n\nFecha: " . madrid_now());
    admin_log('Probar email', $to . ' resultado ' . ($ok ? 'ok' : 'fallo'));
    flash($ok ? 'success' : 'error', $ok ? 'Email de prueba enviado correctamente.' : 'No se pudo enviar el email de prueba. Revisa Brevo y el remitente verificado.');
    redirect_to('/admin/email');
}

function render_page(string $page): void
{
    $titles = [
        'index' => 'Inicio', 'historia' => 'Historia', 'presentacion' => 'Presentación', 'contacto' => 'Contacto', 'fases' => 'Fases', 'fase0' => 'Fase 0', 'fase1' => 'Fase 1', 'fase2' => 'Fase 2', 'fase3' => 'Fase 3', 'fase4' => 'Fase 4', 'fase5' => 'Fase 5', 'fase6' => 'Fase 6', 'fase7' => 'Fase 7', 'fase8' => 'Fase 8', 'fase9' => 'Fase 9',
        'recursos' => 'Recursos', 'consejos' => 'Consejos', 'buscar' => 'Buscar', 'privacidad' => 'Privacidad', 'cookies' => 'Cookies', 'login' => 'Iniciar sesión', 'registro' => 'Registro', 'recuperar' => 'Recuperar contraseña', 'restablecer' => 'Nueva contraseña', 'confirmar-email' => 'Confirmar email', 'perfil' => 'Mi perfil', 'pendiente' => 'Estado de la cuenta', 'sin-acceso' => 'Sin acceso', 'mantenimiento' => 'Mantenimiento'
    ];
    render_layout($titles[$page] ?? APP_NAME, $page, function () use ($page) {
        match ($page) {
            'index' => home_page(),
            'historia' => story_page(),
            'presentacion' => presentation_page(),
            'contacto' => contact_page(),
            'fases' => phases_page(),
            'fase0', 'fase1', 'fase2', 'fase3', 'fase4', 'fase5', 'fase6', 'fase7', 'fase8', 'fase9' => phase_page($page),
            'recursos' => resources_page(),
            'consejos' => tips_page(),
            'buscar' => search_page(),
            'privacidad' => privacy_page(),
            'cookies' => cookies_page(),
            'login' => login_page(),
            'registro' => register_page(),
            'recuperar' => recover_page(),
            'restablecer' => reset_page(),
            'confirmar-email' => confirm_email(),
            'perfil' => profile_page(),
            'pendiente' => pending_page(),
            'sin-acceso' => no_access_page(),
            'mantenimiento' => maintenance_page(site_config()),
            default => print_section('Página', '<p>Contenido no disponible.</p>'),
        };
    });
}

function render_layout(string $title, string $current, callable $content): void
{
    $user = current_user();
    $approvedUser = $user && (bool)$user['acceso_concedido'];
    $progressUser = progress_user();
    $config = site_config();
    $newMessages = 0;
    if (is_admin($user)) {
        $newMessages = (int)db()->query('SELECT COUNT(*) FROM mensajes WHERE leido=0')->fetchColumn();
    }
    ?><!DOCTYPE HTML>
<html lang="es">
<head>
    <title><?= e($title) ?> - <?= APP_NAME ?></title>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="theme-color" content="#0f766e" />
    <?php $desc = page_description($current); $pageUrl = base_url() . (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'); ?>
    <meta name="description" content="<?= e($desc) ?>" />
    <meta property="og:type" content="website" />
    <meta property="og:site_name" content="<?= e(APP_NAME) ?>" />
    <meta property="og:title" content="<?= e($title) ?> - <?= e(APP_NAME) ?>" />
    <meta property="og:description" content="<?= e($desc) ?>" />
    <meta property="og:url" content="<?= e($pageUrl) ?>" />
    <meta property="og:image" content="<?= e(base_url()) ?>/assets/og-image.png" />
    <meta property="og:image:width" content="1200" />
    <meta property="og:image:height" content="630" />
    <meta property="og:locale" content="es_ES" />
    <meta name="twitter:card" content="summary_large_image" />
    <?php if ($current === 'historia' && !story_data()['publica']): ?>
    <meta name="robots" content="noindex, nofollow" />
    <?php endif; ?>
    <link rel="icon" href="/assets/favicon.svg" type="image/svg+xml" />
    <link rel="stylesheet" href="/assets/css/fontawesome-all.min.css" />
    <link rel="stylesheet" href="<?= asset_url('/assets/css/app.css') ?>" />
</head>
<body>
<div id="wrapper">
    <?php $adminPages = ['admin', 'usuarios', 'mensajes', 'configuracion', 'email', 'mantenimiento-admin', 'historial', 'copias']; ?>
    <header class="site-header">
        <div class="container">
            <a href="/index" class="brand"><span class="brand-mark" aria-hidden="true">LCA</span><?= APP_NAME ?></a>
            <button type="button" class="nav-toggle" aria-expanded="false" aria-controls="menu">Menú</button>
            <nav class="site-nav" id="menu" aria-label="Principal">
                <ul>
                    <?php menu_link('/index', 'Inicio', $current === 'index'); ?>
                    <?php if (story_data()['publica']): ?>
                        <?php menu_link('/historia', 'Historia', $current === 'historia'); ?>
                    <?php endif; ?>
                    <?php menu_link('/fases', 'Fases', str_starts_with($current, 'fase')); ?>
                    <?php menu_link('/consejos', 'Consejos', $current === 'consejos'); ?>
                    <?php if (recovery_data()['recursos']): ?>
                        <?php menu_link('/recursos', 'Recursos', $current === 'recursos'); ?>
                    <?php endif; ?>
                    <?php menu_link('/buscar', 'Buscar', $current === 'buscar'); ?>
                    <?php if (!$user): ?>
                        <?php menu_link('/presentacion', 'Presentación', $current === 'presentacion'); ?>
                    <?php endif; ?>
                    <?php if ($user): ?>
                        <?php menu_link('/perfil', 'Mi perfil', $current === 'perfil'); ?>
                    <?php endif; ?>
                    <?php if ($approvedUser && is_admin($user)): ?>
                        <?php menu_link('/admin', 'Admin' . ($newMessages ? ' (' . $newMessages . ')' : ''), in_array($current, $adminPages, true)); ?>
                    <?php endif; ?>
                </ul>
                <ul class="nav-account">
                    <?php if (!$user): ?>
                        <li><a href="/login" class="<?= $current === 'login' ? 'active' : '' ?>">Iniciar sesión</a></li>
                        <li><a href="/registro" class="button primary">Registrarse</a></li>
                    <?php else: ?>
                        <li><form method="post" action="/logout"><input type="hidden" name="_csrf" value="<?= csrf_token() ?>"><input type="submit" class="button" value="Cerrar sesión"></form></li>
                    <?php endif; ?>
                </ul>
            </nav>
        </div>
    </header>
    <?php if ($approvedUser && is_admin($user) && in_array($current, $adminPages, true)): ?>
    <nav class="subnav" aria-label="Administración"><div class="container"><ul>
        <?php menu_link('/admin', 'Panel', $current === 'admin'); ?>
        <?php menu_link('/admin/usuarios', 'Usuarios', $current === 'usuarios'); ?>
        <?php menu_link('/admin/mensajes', 'Mensajes' . ($newMessages ? ' (' . $newMessages . ')' : ''), $current === 'mensajes'); ?>
        <?php menu_link('/admin/configuracion', 'Contacto', $current === 'configuracion'); ?>
        <?php menu_link('/admin/email', 'Email', $current === 'email'); ?>
        <?php menu_link('/admin/mantenimiento', 'Mantenimiento' . ((bool)$config['mantenimiento_activo'] ? ' (activo)' : ''), $current === 'mantenimiento-admin'); ?>
        <?php menu_link('/admin/historial', 'Historial', $current === 'historial'); ?>
        <?php menu_link('/admin/copias', 'Copias', $current === 'copias'); ?>
    </ul></div></nav>
    <?php endif; ?>
    <?php $content(); ?>
    <footer id="footer"><div class="inner"><ul class="copyright"><li>&copy; <?= APP_NAME ?></li><li><a href="/contacto">Contacto</a></li><li><a href="/privacidad">Privacidad</a></li><li><a href="/cookies">Cookies</a></li></ul><p class="footer-note">Esta guía es orientativa y no sustituye la valoración de tu fisioterapeuta o médico.</p></div></footer>
</div>
<?php if ($progressUser): ?>
<script type="application/json" id="progress-data"><?= json_encode(['ids' => progress_ids((int)$progressUser['id']), 'csrf' => csrf_token()], JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php endif; ?>
<script src="<?= asset_url('/assets/js/app.js') ?>"></script>
</body>
</html><?php
}

// Descripcion para buscadores y para la vista previa al compartir el enlace
function page_description(string $page): string
{
    $default = 'Guía gratuita para la recuperación del ligamento cruzado anterior: diez fases, desde el pre-operatorio hasta la vuelta completa, con vídeos de cada ejercicio.';
    if (preg_match('/^fase(\d)$/', $page, $m)) {
        $f = recovery_data()['fases'][(int)$m[1]] ?? null;
        if ($f) {
            $n = count(phase_videos((int)$m[1]));
            return 'Fase ' . $m[1] . ' de la recuperación de LCA: ' . $f['etapa'] . ' (' . strtolower($f['semanas']) . '). ' . $f['descripcion'] . ($n ? ' ' . $n . ' ' . ($n === 1 ? 'ejercicio' : 'ejercicios') . ' en vídeo.' : '');
        }
    }
    return match ($page) {
        'fases' => 'Las diez fases de la recuperación del ligamento cruzado anterior, con las semanas orientativas y los ejercicios en vídeo de cada una.',
        'consejos' => 'Pautas generales para progresar en la recuperación del ligamento cruzado anterior sin forzar la rodilla.',
        'presentacion' => 'Qué es esta guía de recuperación de LCA, cómo usarla y para qué sirve crear una cuenta.',
        'historia' => (string)(story_data()['subtitulo'] ?? $default),
        default => $default,
    };
}

function menu_link(string $href, string $label, bool $active): void
{
    echo '<li><a href="' . e($href) . '"' . ($active ? ' class="active" aria-current="page"' : '') . '>' . e($label) . '</a></li>';
}

// Añade ?v=fecha al CSS/JS para que el navegador cargue la version nueva tras subir cambios.
function asset_url(string $path): string
{
    $file = __DIR__ . $path;
    return e($path . (is_file($file) ? '?v=' . filemtime($file) : ''));
}

function print_section(string $heading, string $html): void
{
    echo '<div id="main" class="alt"><section><div class="inner"><header class="major"><h1>' . e($heading) . '</h1></header>' . $html . '</div></section></div>';
}

function status_page(string $heading, string $message, array $actions = []): void
{
    $html = '<div class="status-page"><p class="notice">' . e($message) . '</p>';
    if ($actions) {
        $html .= '<ul class="actions">';
        foreach ($actions as $i => $action) {
            [$href, $label] = $action;
            $class = $i === 0 ? 'button primary' : 'button';
            $html .= '<li><a class="' . $class . '" href="' . e($href) . '">' . e($label) . '</a></li>';
        }
        $html .= '</ul>';
    }
    $html .= '</div>';
    print_section($heading, $html);
}

// Progreso: ejercicios marcados como hechos -------------------------------------
// Sin cuenta se guardan en el navegador (assets/js/app.js). Con una cuenta activa,
// en la tabla progreso, y el navegador los envia con POST /progreso.

// Usuario que puede guardar progreso en su cuenta (con sesion y sin bloquear)
function progress_user(): ?array
{
    $user = current_user();
    return $user && (bool)$user['acceso_concedido'] ? $user : null;
}

function progress_ids(int $userId): array
{
    $stmt = db()->prepare('SELECT video_id FROM progreso WHERE usuario_id=? ORDER BY hecho_en');
    $stmt->execute([$userId]);
    return array_values(array_intersect($stmt->fetchAll(PDO::FETCH_COLUMN), assigned_video_ids()));
}

// Ids de los videos asignados a alguna fase: solo esos se pueden marcar
function assigned_video_ids(): array
{
    $ids = [];
    foreach (recovery_data()['videos'] as $v) {
        if ($v['fase'] !== null) $ids[] = (string)$v['id'];
    }
    return $ids;
}

// Resumen por fase: [n => ['hechos' => x, 'total' => y]] (solo fases con videos)
function progress_summary(array $doneIds): array
{
    $summary = [];
    foreach (recovery_data()['fases'] as $n => $f) {
        $ids = array_column(phase_videos((int)$n), 'id');
        if ($ids) {
            $summary[(int)$n] = ['hechos' => count(array_intersect($ids, $doneIds)), 'total' => count($ids)];
        }
    }
    return $summary;
}

function progress_api(): never
{
    header('Content-Type: application/json; charset=utf-8');
    $user = progress_user();
    if (!$user) {
        http_response_code(403);
        echo json_encode(['ok' => false]);
        exit;
    }
    $valid = assigned_video_ids();
    $ids = array_values(array_intersect(array_filter(array_map('trim', explode(',', (string)($_POST['ids'] ?? '')))), $valid));
    $action = (string)($_POST['accion'] ?? '');
    $uid = (int)$user['id'];
    if ($action === 'marcar' || $action === 'importar') {
        $stmt = db()->prepare('INSERT IGNORE INTO progreso (usuario_id, video_id, hecho_en) VALUES (?, ?, ?)');
        foreach ($ids as $id) $stmt->execute([$uid, $id, madrid_now()]);
    } elseif ($action === 'desmarcar') {
        $stmt = db()->prepare('DELETE FROM progreso WHERE usuario_id=? AND video_id=?');
        foreach ($ids as $id) $stmt->execute([$uid, $id]);
    } else {
        http_response_code(400);
        echo json_encode(['ok' => false]);
        exit;
    }
    echo json_encode(['ok' => true, 'ids' => progress_ids($uid)]);
    exit;
}

function progress_bar_html(int $done, int $total): string
{
    $pct = $total ? (int)round($done / $total * 100) : 0;
    return '<span class="mini-progress" role="img" aria-label="' . $done . ' de ' . $total . ' hechos"><span style="width:' . $pct . '%"></span></span>';
}

// Historia del protagonista (app/historia.php)
function story_data(): array
{
    static $data = null;
    if ($data === null) {
        $data = load_data_file(__DIR__ . '/app/historia.php');
        $data['publica'] = (bool)($data['publica'] ?? false);
    }
    return $data;
}

// Publicada: la ve todo el mundo. Sin publicar: solo un administrador.
function story_visible(): bool
{
    return story_data()['publica'] || is_admin(current_user());
}

function story_photo_html(array $story): string
{
    $foto = (string)($story['foto'] ?? '');
    if ($foto !== '' && is_file(__DIR__ . $foto)) {
        return '<img src="' . asset_url($foto) . '" alt="' . e($story['foto_alt'] ?? '') . '" loading="lazy">';
    }
    return '<div class="photo-placeholder" role="img" aria-label="Foto pendiente"><i class="far fa-image" aria-hidden="true"></i><span>Foto pendiente</span></div>';
}

function story_page(): void
{
    $story = story_data();
    $fases = recovery_data()['fases'];
    $fase = $story['fase_actual'];
    ?><div id="main"><section><div class="inner">
    <?php if (!$story['publica']): ?>
        <p class="notice warning"><strong>Borrador oculto:</strong> solo lo ves tú porque eres administrador. Para publicarlo, pon <code>'publica' => true</code> en <code>app/historia.php</code>.</p>
    <?php endif; ?>
    <div class="story">
        <header class="story-head">
            <div>
                <h1>La historia de <?= e($story['nombre']) ?></h1>
                <p class="lead"><?= e($story['subtitulo']) ?></p>
            </div>
            <figure class="story-photo"><?= story_photo_html($story) ?></figure>
        </header>
        <div class="prose">
            <?php foreach ($story['secciones'] as $sec): ?>
                <h2><?= e($sec['titulo']) ?></h2>
                <?php foreach ($sec['parrafos'] as $p): ?><p><?= e($p) ?></p><?php endforeach; ?>
            <?php endforeach; ?>
            <?php if ($fase !== null && isset($fases[$fase])): ?>
                <h2>Dónde está ahora</h2>
                <p class="story-now"><span class="route-num"><?= (int)$fase ?></span>
                    <span>Ahora mismo está en la <strong>fase <?= (int)$fase ?></strong>: <?= e($fases[$fase]['etapa']) ?> (<?= e(strtolower($fases[$fase]["semanas"])) ?>).
                    <a href="/fase<?= (int)$fase ?>">Ver esa fase <i class="fas fa-arrow-right" aria-hidden="true"></i></a></span></p>
            <?php endif; ?>
        </div>
        <ul class="actions">
            <li><a class="button primary" href="/fases">Ver las fases</a></li>
            <li><a class="button" href="/consejos">Antes de empezar</a></li>
        </ul>
    </div>
    </div></section></div><?php
}

function presentation_page(): void
{
    $user = current_user();
    $faq = [
        ['¿Necesito una cuenta para ver los ejercicios?', 'No. Las fases, los vídeos y los consejos se pueden ver sin registrarse.'],
        ['¿Para qué sirve crear una cuenta?', 'Para guardar tu progreso. Los ejercicios que marques como hechos se guardan en tu cuenta y los ves en el móvil y en el ordenador. Sin cuenta, se guardan solo en el navegador que estés usando.'],
        ['Ya había marcado ejercicios antes de registrarme', 'Al iniciar sesión en ese mismo navegador, los ejercicios que tenías marcados se pasan a tu cuenta automáticamente.'],
        ['¿Sustituye esta guía a mi fisioterapeuta?', 'No. Es un apoyo para seguir el proceso de forma ordenada. Los tiempos y los ejercicios deben adaptarse a lo que indique tu fisioterapeuta o médico.'],
        ['No me llega el email para recuperar la contraseña', 'La web intenta enviarlo automáticamente. Si falla, se avisa a un administrador para que pueda cambiarla a mano.'],
        ['¿Puedo cambiar mis datos?', 'Sí. Con la sesión iniciada, entra en Mi perfil para cambiar tu nombre, teléfono o contraseña.'],
    ];
    ?><div id="main"><section><div class="inner">
    <header class="major"><h1>Presentación</h1><p>Qué es esta guía y cómo usarla.</p></header>
    <div class="prose">
        <p>Esta web organiza la recuperación de una lesión de ligamento cruzado anterior en <strong>diez fases</strong>, desde la preparación antes de la cirugía hasta la vuelta completa a la actividad. En cada fase encontrarás sus objetivos, las semanas aproximadas y los vídeos de los ejercicios con su explicación.</p>
        <p>Todo el contenido es libre: puedes ver las fases y los vídeos sin registrarte. Si <strong>creas una cuenta</strong>, los ejercicios que marques como hechos se guardan en ella y puedes seguir tu progreso desde cualquier dispositivo.</p>
    </div>
    <ul class="actions"><li><a class="button primary" href="/fases">Ver las fases</a></li><?php if (!$user): ?><li><a class="button" href="/registro">Crear una cuenta</a></li><?php endif; ?></ul>

    <h2 id="preguntas" class="section-title">Preguntas frecuentes</h2>
    <div class="faq-list">
        <?php foreach ($faq as [$q, $a]): ?>
            <details><summary><?= e($q) ?></summary><p><?= e($a) ?></p></details>
        <?php endforeach; ?>
    </div>
    <p class="muted">¿Tienes otra duda? <a href="/contacto">Escríbenos</a>.</p>
    </div></section></div><?php
}

function tips_page(): void
{
    $tips = [
        ['fa-chart-line', 'Progresión', 'No avances de fase solo por el calendario. La movilidad, el control y la fuerza tienen que acompañar.'],
        ['fa-hand-paper', 'Escucha a tu rodilla', 'Si un ejercicio provoca dolor fuerte, bloqueo o inflamación importante, para y coméntalo con tu fisioterapeuta.'],
        ['fa-clipboard-list', 'Lleva un registro', 'Anota los ejercicios que haces, las molestias y los cambios. Ayuda a ver avances y a detectar sobrecargas.'],
        ['fa-bed', 'Descansa', 'El descanso también forma parte del proceso. Alterna cargas y respeta los días de recuperación.'],
        ['fa-snowflake', 'Controla la inflamación', 'Sobre todo al principio: frío, elevación de la pierna y no pasarse con la carga.'],
        ['fa-comments', 'Pregunta', 'Si tienes dudas sobre el acceso o el contenido, usa la página de contacto.'],
    ];
    ?><div id="main"><section><div class="inner">
    <header class="major"><h1>Consejos</h1><p>Pautas generales para avanzar sin forzar. Léelas antes de empezar cada fase.</p></header>
    <div class="advice-grid">
        <?php foreach ($tips as [$icon, $title, $text]): ?>
            <article><span class="icon-dot" aria-hidden="true"><i class="fas <?= e($icon) ?>"></i></span><h3><?= e($title) ?></h3><p><?= e($text) ?></p></article>
        <?php endforeach; ?>
    </div>
    <p class="notice warning"><strong>Importante:</strong> esta guía es orientativa y no sustituye la valoración de tu fisioterapeuta o médico.</p>
    </div></section></div><?php
}

function resources_page(): void
{
    $recursos = recovery_data()['recursos'];
    // Sin documentos, match_route redirige a /fases antes de llegar aqui
    $html = '<p class="lead">Documentos y material de apoyo para consultar durante el proceso.</p><ul class="resource-list">';
    foreach ($recursos as $r) {
        $url = (string)($r['url'] ?? '');
        $isPdf = str_ends_with(strtolower($url), '.pdf');
        $html .= '<li><a href="' . e($url) . '" target="_blank" rel="noopener">'
            . '<span class="icon-dot" aria-hidden="true"><i class="' . ($isPdf ? 'far fa-file-pdf' : 'fas fa-link') . '"></i></span>'
            . '<span><strong>' . e($r['titulo'] ?? $url) . '</strong>'
            . (!empty($r['descripcion']) ? '<small>' . e($r['descripcion']) . '</small>' : '')
            . '</span></a></li>';
    }
    $html .= '</ul>';
    print_section('Recursos', $html);
}

function home_page(): void
{
    $user = current_user();
    $data = recovery_data();
    $assigned = array_filter($data['videos'], fn($v) => $v['fase'] !== null);
    $totalVideos = count($assigned);
    // Solo se promete un dato de la ficha cuando la mayoria de ejercicios lo tienen
    $fields = [];
    foreach (['objetivo' => 'objetivo', 'series' => 'series', 'precauciones' => 'precauciones'] as $key => $label) {
        if (count(array_filter($assigned, fn($v) => trim((string)($v[$key] ?? '')) !== '')) >= $totalVideos / 2) $fields[] = $label;
    }
    $fieldText = match (count($fields)) {
        0 => '',
        1 => $fields[0],
        default => implode(', ', array_slice($fields, 0, -1)) . ' y ' . end($fields),
    };
    $videoText = $fieldText !== ''
        ? $totalVideos . ' vídeos de ejercicios, cada uno con su ' . $fieldText . '.'
        : $totalVideos . ' vídeos de ejercicios, ordenados por fase.';
    $story = story_visible() ? story_data() : null;
    ?><div id="main"><div class="inner">
    <section class="hero<?= $story ? ' has-photo' : '' ?>">
        <div class="hero-text">
        <h1>Tu recuperación, fase a fase</h1>
        <p class="lead">Una guía ordenada para la recuperación del ligamento cruzado anterior, desde el pre-operatorio hasta la vuelta completa a la actividad: qué toca en cada etapa y los vídeos de cada ejercicio con su explicación.</p>
        <ul class="actions">
            <li><a class="button primary" href="/fases">Ver las fases</a></li>
            <?php if ($user): ?>
                <li><a class="button" href="/perfil">Mi progreso</a></li>
            <?php else: ?>
                <li><a class="button" href="/consejos">Antes de empezar</a></li>
            <?php endif; ?>
        </ul>
        <?php if (!$user): ?>
            <p class="hero-note"><a href="/registro">Crea una cuenta</a> para guardar tu progreso en todos tus dispositivos.</p>
        <?php endif; ?>
        </div>
        <?php if ($story): ?>
            <figure class="hero-photo">
                <?php if (!$story['publica']): ?><span class="draft-badge">Borrador oculto</span><?php endif; ?>
                <?= story_photo_html($story) ?>
                <figcaption><a href="/historia">Conoce la historia de <?= e($story['nombre']) ?> <i class="fas fa-arrow-right" aria-hidden="true"></i></a></figcaption>
            </figure>
        <?php endif; ?>
    </section>

    <section class="route" aria-labelledby="route-title">
        <div class="route-head">
            <h2 id="route-title">El camino, en <?= count($data['fases']) ?> fases</h2>
            <p class="muted"><?= e($videoText) ?> Las semanas son orientativas.</p>
        </div>
        <ol class="route-map">
            <?php foreach ($data['fases'] as $n => $f):
                $phaseVideos = phase_videos((int)$n);
                $count = count($phaseVideos);
                $tag = 'a';
                $attrs = ' href="/fase' . (int)$n . '" data-video-ids="' . e(implode(',', array_column($phaseVideos, 'id'))) . '"'; ?>
                <li><<?= $tag ?> class="route-step<?= $count ? ' has-videos' : '' ?>"<?= $attrs ?>>
                    <span class="route-num"><?= (int)$n ?></span>
                    <span class="route-text"><strong><?= str_replace('-', "\u{2011}", e($f['etapa'])) ?></strong><span class="route-weeks"><?= e($f['semanas']) ?></span>
                    <span class="route-status"><?= $count ? $count . ' ' . ($count === 1 ? 'vídeo' : 'vídeos') : 'Próximamente' ?></span></span>
                </<?= $tag ?>></li>
            <?php endforeach; ?>
        </ol>
        <p class="route-more">
            <a href="/consejos">Consejos para progresar sin forzar <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
            <?php if ($data['recursos']): ?><a href="/recursos">Documentos y recursos <i class="fas fa-arrow-right" aria-hidden="true"></i></a><?php endif; ?>
        </p>
    </section>
    </div></div><?php
}

// Datos de fases y videos (app/videos.php)
function recovery_data(): array
{
    static $data = null;
    if ($data === null) {
        $data = load_data_file(__DIR__ . '/app/videos.php');
    }
    return $data;
}

function phase_videos(int $phase): array
{
    $videos = array_values(array_filter(recovery_data()['videos'], fn($v) => $v['fase'] === $phase));
    usort($videos, fn($a, $b) => $a['n'] <=> $b['n']);
    return $videos;
}

function exercise_facts_html(array $v): string
{
    $fields = [['objetivo', 'Objetivo', ''], ['series', 'Series / repeticiones', ''], ['precauciones', 'Precauciones', 'warn']];
    $html = '';
    foreach ($fields as [$key, $label, $class]) {
        if (trim((string)($v[$key] ?? '')) !== '') {
            $html .= '<div class="exercise-fact ' . $class . '"><dt>' . e($label) . '</dt><dd>' . e($v[$key]) . '</dd></div>';
        }
    }
    return $html !== ''
        ? '<dl class="exercise-facts">' . $html . '</dl>'
        : '<p class="exercise-empty">Este ejercicio aún no tiene ficha. Sigue las indicaciones del vídeo y de tu fisioterapeuta.</p>';
}

function phases_page(): void
{
    $data = recovery_data();
    echo '<div id="main"><section><div class="inner">' . notices();
    echo '<header class="major"><h1>Fases de recuperación</h1><p>Diez etapas, desde la preparación antes de la cirugía hasta la vuelta completa a la actividad. Las semanas son orientativas: avanza cuando lo indique tu fisioterapeuta.</p></header>';
    echo '<p class="notice warning care-note"><i class="fas fa-user-md" aria-hidden="true"></i> <span>Esta guía es orientativa y <strong>no sustituye la valoración de tu fisioterapeuta o médico</strong>. Cada recuperación es distinta: consulta antes de empezar una fase nueva.</span></p>';
    echo '<ol class="timeline">';
    foreach ($data['fases'] as $n => $f) {
        $phaseVideos = phase_videos((int)$n);
        $count = count($phaseVideos);
        $ids = e(implode(',', array_column($phaseVideos, 'id')));
        echo '<li><a class="timeline-item' . ($count ? ' has-videos' : '') . '" href="/fase' . (int)$n . '" data-video-ids="' . $ids . '">'
            . '<span class="timeline-num">' . (int)$n . '</span>'
            . '<div class="timeline-body"><h3>Fase ' . (int)$n . ' · ' . e($f['etapa']) . '</h3>'
            . '<span class="timeline-meta">' . e($f['semanas']) . '</span>'
            . '<p>' . e($f['descripcion']) . '</p></div>'
            . '<span class="timeline-count" data-total="' . $count . '">' . ($count ? $count . ' ' . ($count === 1 ? 'ejercicio' : 'ejercicios') : 'Próximamente') . '</span>'
            . '</a></li>';
    }
    echo '</ol></div></section></div>';
}

function phase_page(string $page): void
{
    $n = (int)str_replace('fase', '', $page);
    $fases = recovery_data()['fases'];
    $fase = $fases[$n] ?? null;
    if (!$fase) {
        print_section('Fase', '<p>Esta fase no existe.</p><p><a class="button" href="/fases">Volver a fases</a></p>');
        return;
    }
    $videos = phase_videos($n);
    $first = $videos[0] ?? null;

    echo '<div id="main"><section><div class="inner">';
    echo '<div class="phase-head"><div class="breadcrumb"><a href="/fases">Fases</a> / Fase ' . $n . '</div>'
        . '<h1>Fase ' . $n . ' · ' . e($fase['etapa']) . '</h1>'
        . '<div class="phase-meta"><span class="chip"><i class="far fa-calendar" aria-hidden="true"></i>' . e($fase['semanas']) . '</span>'
        . '<span class="chip' . ($videos ? ' accent' : '') . '"><i class="fas fa-play" aria-hidden="true"></i>' . ($videos ? count($videos) . ' ' . (count($videos) === 1 ? 'ejercicio' : 'ejercicios') : 'Sin vídeos todavía') . '</span></div>'
        . '<p class="lead">' . e($fase['descripcion']) . '</p></div>';

    // Mientras los ejercicios no tengan series, se avisa arriba de que no hay pautas personalizadas
    if ($videos && !array_filter($videos, fn($v) => trim((string)($v['series'] ?? '')) !== '')) {
        echo '<p class="notice warning care-note"><i class="fas fa-user-md" aria-hidden="true"></i> <span><strong>Antes de empezar:</strong> estos ejercicios no incluyen series ni pautas personalizadas. Pregunta a tu fisioterapeuta cuántas repeticiones hacer, cuáles te convienen ahora y cuándo pasar a la siguiente fase.</span></p>';
    }

    $safetyNote = '<p class="safety-note"><i class="fas fa-info-circle" aria-hidden="true"></i><span>Esta guía no sustituye a tu fisioterapeuta. Si aparece dolor fuerte, inflamación o bloqueo, para y consúltalo.</span></p>';

    if (!$first) {
        // Fase sin videos: se propone repasar la fase anterior que si tenga (o la siguiente si no hay)
        $other = null;
        for ($i = $n - 1; $i >= 0 && $other === null; $i--) {
            if (phase_videos($i)) $other = $i;
        }
        for ($i = $n + 1; isset($fases[$i]) && $other === null; $i++) {
            if (phase_videos($i)) $other = $i;
        }
        echo '<div class="phase-empty"><span class="icon-dot" aria-hidden="true"><i class="fas fa-video"></i></span>'
            . '<h2>Los vídeos de esta fase aún no están publicados</h2>'
            . '<p>Sigue las pautas de tu fisioterapeuta. Mientras tanto, puedes repasar los consejos generales.</p>'
            . '<ul class="actions">';
        if ($other !== null) {
            echo '<li><a class="button primary" href="/fase' . $other . '">' . ($other < $n ? 'Repasar la fase ' : 'Ir a la fase ') . $other . '</a></li>';
        }
        echo '<li><a class="button" href="/consejos">Ver consejos</a></li></ul>' . $safetyNote . '</div>';
    } else {
        $json = json_encode(array_map(fn($v) => [
            'n' => $v['n'], 'id' => $v['id'], 'titulo' => $v['titulo'],
            'objetivo' => $v['objetivo'] ?? '', 'series' => $v['series'] ?? '', 'precauciones' => $v['precauciones'] ?? '',
            'horizontal' => ($v['formato'] ?? '') === 'horizontal',
        ], $videos), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
        $firstHorizontal = ($first['formato'] ?? '') === 'horizontal';

        echo '<div class="player" data-player>';
        echo '<div class="player-main">'
            . '<div class="exercise-picker"><label for="ex-select">Ejercicio</label><select id="ex-select" data-ex-select>';
        foreach ($videos as $i => $v) {
            echo '<option value="' . $i . '">' . ($i + 1) . '. ' . e($v['titulo']) . '</option>';
        }
        echo '</select></div>'
            . '<div class="player-stage' . ($firstHorizontal ? ' is-horizontal' : '') . '">'
            . '<div class="player-video"><iframe src="https://www.youtube-nocookie.com/embed/' . e($first['id']) . '" title="' . e($first['titulo']) . '" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen loading="lazy"></iframe></div>'
            . '<div class="exercise">'
            . '<div class="exercise-top"><span class="exercise-counter" data-ex-counter>Ejercicio 1 de ' . count($videos) . '</span>'
            . '<button type="button" class="done-toggle" data-ex-done aria-pressed="false" hidden><i class="fas fa-check" aria-hidden="true"></i><span>Marcar como hecho</span></button></div>'
            . '<h2 data-ex-title>' . e($first['titulo']) . '</h2>'
            . '<div data-ex-facts>' . exercise_facts_html($first) . '</div>'
            . '<div class="exercise-nav"><button type="button" class="button" data-ex-prev disabled><i class="fas fa-arrow-left" aria-hidden="true"></i>Anterior</button>'
            . '<button type="button" class="button primary" data-ex-next' . (count($videos) < 2 ? ' disabled' : '') . '>Siguiente<i class="fas fa-arrow-right" aria-hidden="true"></i></button>'
            . '<a class="yt-link" data-ex-youtube href="https://www.youtube.com/watch?v=' . e($first['id']) . '" target="_blank" rel="noopener"><i class="fab fa-youtube" aria-hidden="true"></i>Abrir en YouTube</a></div>'
            . $safetyNote
            . '</div></div></div>';

        echo '<aside class="playlist" aria-label="Ejercicios de la fase"><div class="playlist-head"><strong>Ejercicios</strong><span data-progress>' . count($videos) . '</span></div>'
            . '<div class="playlist-progress" data-progress-bar hidden><span></span></div>';
        if (count($videos) > 8) {
            echo '<div class="playlist-filter"><label class="visually-hidden" for="ex-filter">Buscar ejercicio</label><input id="ex-filter" type="search" placeholder="Buscar ejercicio…" autocomplete="off"></div>';
        }
        echo '<ol>';
        foreach ($videos as $i => $v) {
            echo '<li><button type="button" data-index="' . $i . '"' . ($i === 0 ? ' aria-current="true"' : '') . '><span class="num">' . ($i + 1) . '</span><span>' . e($v['titulo']) . '</span><i class="fas fa-check done-mark" aria-hidden="true"></i></button></li>';
        }
        $user = current_user();
        if (progress_user()) {
            $saveNote = '<i class="fas fa-cloud" aria-hidden="true"></i><span>Tu progreso se guarda en tu cuenta.</span>';
        } elseif ($user) {
            $saveNote = '<i class="fas fa-info-circle" aria-hidden="true"></i><span>Tu cuenta está bloqueada: el progreso se guarda solo en este navegador.</span>';
        } else {
            $saveNote = '<i class="fas fa-info-circle" aria-hidden="true"></i><span>Se guarda en este navegador. <a href="/registro">Crea una cuenta</a> o <a href="/login">entra</a> para no perderlo.</span>';
        }
        echo '</ol><p class="save-note" data-save-note hidden>' . $saveNote . '</p><div class="playlist-foot" data-progress-reset hidden><button type="button" class="link-button">Desmarcar todos</button></div></aside></div>';
        echo '<script type="application/json" id="phase-videos-data">' . $json . '</script>';
    }

    $prev = $n > 0 && isset($fases[$n - 1]) ? $n - 1 : null;
    $next = isset($fases[$n + 1]) ? $n + 1 : null;

    $criterios = array_filter(array_map('trim', $fase['criterios'] ?? []));
    if ($criterios) {
        echo '<section class="criteria"><h2>' . ($next !== null ? 'Para pasar a la fase ' . $next : 'Para dar por completada la recuperación') . '</h2>'
            . '<p class="muted">Además de las semanas, comprueba con tu fisioterapeuta que cumples:</p><ul class="check-list">';
        foreach ($criterios as $c) {
            echo '<li><i class="fas fa-check-circle" aria-hidden="true"></i>' . e($c) . '</li>';
        }
        echo '</ul></section>';
    }
    echo '<nav class="phase-pager" aria-label="Otras fases">';
    // Las fases 1 a 6 comparten nombre: las semanas son lo que las distingue
    if ($prev !== null) echo '<a class="prev" href="/fase' . $prev . '"><small class="muted"><i class="fas fa-arrow-left" aria-hidden="true"></i> Fase anterior</small><strong>Fase ' . $prev . ' · ' . e($fases[$prev]['etapa']) . '</strong><span class="pager-weeks">' . e($fases[$prev]['semanas']) . '</span></a>';
    if ($next !== null) echo '<a class="next" href="/fase' . $next . '"><small class="muted">Fase siguiente <i class="fas fa-arrow-right" aria-hidden="true"></i></small><strong>Fase ' . $next . ' · ' . e($fases[$next]['etapa']) . '</strong><span class="pager-weeks">' . e($fases[$next]['semanas']) . '</span></a>';
    echo '</nav></div></section></div>';
}

function search_page(): void
{
    $q = trim((string)($_GET['q'] ?? ''));
    // Paginas + ejercicios (cada ejercicio enlaza a su fase y se abre directamente)
    $catalog = page_catalog();
    if (!recovery_data()['recursos']) {
        $catalog = array_values(array_filter($catalog, fn($p) => $p['url'] !== '/recursos'));
    }
    $fases = recovery_data()['fases'];
    foreach (array_keys($fases) as $f) {
        foreach (phase_videos((int)$f) as $pos => $v) {
            $catalog[] = ['tipo' => 'Ejercicio', 'titulo' => $v['titulo'], 'descripcion' => 'Fase ' . $f . ' · ' . $fases[$f]['etapa'], 'url' => '/fase' . $f . '#ejercicio-' . ($pos + 1), 'texto' => $v['objetivo'] . ' ' . $v['precauciones']];
        }
    }
    $norm = fn(string $s) => strtolower(strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'ñ' => 'n', 'Ñ' => 'n']));
    $results = $q === '' ? [] : array_filter($catalog, fn($p) => str_contains($norm(implode(' ', $p)), $norm($q)));
    ?><div id="main"><section><div class="inner"><header class="major"><h1>Buscar</h1><p>Busca una fase, una página o un ejercicio por su nombre.</p></header>
    <form method="get" action="/buscar" class="admin-filter-form"><label class="visually-hidden" for="q">Buscar</label><input id="q" type="search" name="q" value="<?= e($q) ?>" placeholder="Por ejemplo: extensión, gemelo, fase 2…" autofocus><ul class="actions"><li><input class="primary" type="submit" value="Buscar"></li></ul></form>
    <?php if ($q !== ''): ?>
    <p class="muted"><?= count($results) ?> resultado<?= count($results) === 1 ? '' : 's' ?> para «<?= e($q) ?>»</p>
    <?php if ($results): ?><div class="table-wrap"><table><tbody><?php foreach ($results as $p): ?><tr><td><strong><a href="<?= e($p['url']) ?>"><?= e($p['titulo']) ?></a></strong></td><td><span class="status<?= $p['tipo'] === 'Ejercicio' ? ' primary' : '' ?>"><?= e($p['tipo']) ?></span></td><td class="muted"><?= e($p['descripcion']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    <?php endif; ?>
    </div></section></div><?php
}

function recover_page(): void
{
    print_section('Recuperar contraseña', notices() . '<p>Escribe el email de tu cuenta. La web intentará enviar un enlace; si InfinityFree no lo permite, se avisará a administración para cambiarla manualmente.</p><form method="post" action="/recuperar"><input type="hidden" name="_csrf" value="' . csrf_token() . '"><div class="fields"><div class="field"><label>Email</label><input type="email" name="email" required></div></div><ul class="actions"><li><input class="primary" type="submit" value="Solicitar nueva contraseña"></li><li><a class="button" href="/login">Volver</a></li></ul></form>');
}

function reset_page(): void
{
    $token = trim((string)($_GET['token'] ?? $_POST['token'] ?? ''));
    if ($token === '') {
        print_section('Nueva contraseña', notices() . '<p class="notice error">El enlace no es válido o está incompleto.</p><p><a class="button" href="/recuperar">Pedir otro enlace</a></p>');
        return;
    }
    print_section('Nueva contraseña', notices() . '<form method="post" action="/restablecer"><input type="hidden" name="_csrf" value="' . csrf_token() . '"><input type="hidden" name="token" value="' . e($token) . '"><div class="fields"><div class="field"><label>Nueva contraseña</label><input type="password" name="password" minlength="8" required></div></div><ul class="actions"><li><input class="primary" type="submit" value="Guardar contraseña"></li></ul></form>');
}

function login_page(): void
{
    $notice = isset($_GET['logout']) ? '<p class="notice success">Sesión cerrada correctamente.</p>' : '';
    $notice .= isset($_GET['error']) ? '<p class="notice error">No hemos podido iniciar sesión. Revisa email y contraseña.</p>' : '';
    $notice .= isset($_GET['blocked']) ? '<p class="notice error">Demasiados intentos. Espera unos minutos y vuelve a probar.</p>' : '';
    print_section('Iniciar sesión', $notice . '<form method="post" action="/login"><input type="hidden" name="_csrf" value="' . csrf_token() . '"><div class="fields"><div class="field"><label>Email</label><input type="email" name="username" required></div><div class="field"><label>Contraseña</label><input type="password" name="password" required></div></div><ul class="actions"><li><input type="submit" value="Entrar" class="primary"></li><li><a href="/registro" class="button">Crear cuenta</a></li><li><a href="/recuperar" class="button">He olvidado mi contraseña</a></li></ul></form>');
}

function register_page(): void
{
    $error = flash('error');
    $html = ($error ? '<p class="notice error">' . e($error) . '</p>' : '') . '<form method="post" action="/registro"><input type="hidden" name="_csrf" value="' . csrf_token() . '"><div class="fields"><div class="field half"><label>Nombre</label><input name="nombre" required></div><div class="field half"><label>Apellidos</label><input name="apellidos" required></div><div class="field half"><label>Email</label><input type="email" name="email" required></div><div class="field half"><label>Teléfono</label><input name="telefono"></div><div class="field"><label>Contraseña</label><input type="password" name="password" minlength="8" required><small>Mínimo 8 caracteres, con letras y números.</small></div><div class="field"><label>Motivo por el que solicitas acceso</label><textarea name="observaciones" rows="4" maxlength="500" placeholder="Cuéntanos brevemente por que necesitas acceso"></textarea></div></div><ul class="actions"><li><input class="primary" type="submit" value="Crear cuenta"></li></ul></form>';
    print_section('Registro', $html);
}

function profile_page(): void
{
    $user = require_login();
    $error = flash('error');
    $success = flash('success');
    $html = ($error ? '<p class="notice error">' . e($error) . '</p>' : '') . ($success ? '<p class="notice success">' . e($success) . '</p>' : '');
    $estado = (bool)$user['acceso_concedido'] ? '<span class="status approved">Activa</span>' : '<span class="status pending">Bloqueada</span>';
    $html .= progress_profile_html($user);
    $html .= '<h2 class="section-title">Datos de la cuenta</h2><div class="profile-summary"><article><strong>Estado</strong>' . $estado . '</article><article><strong>Registro</strong>' . e((string)$user['creado_en']) . '</article><article><strong>Último acceso</strong>' . e((string)($user['ultimo_login_en'] ?? '')) . '</article></div>';
    $html .= '<form method="post" action="/perfil"><input type="hidden" name="_csrf" value="' . csrf_token() . '"><div class="fields"><div class="field half"><label>Nombre</label><input name="nombre" value="' . e($user['nombre']) . '" required></div><div class="field half"><label>Apellidos</label><input name="apellidos" value="' . e($user['apellidos']) . '" required></div><div class="field half"><label>Email</label><input value="' . e($user['email']) . '" disabled></div><div class="field half"><label>Teléfono</label><input name="telefono" value="' . e($user['telefono']) . '"></div><div class="field half"><label>Contraseña actual</label><input type="password" name="password_actual"></div><div class="field half"><label>Nueva contraseña</label><input type="password" name="password_nueva" minlength="8"></div></div><ul class="actions"><li><input class="primary" type="submit" value="Guardar"></li></ul></form>';
    $html .= user_message_history($user);
    print_section('Mi perfil', $html);
}

function progress_profile_html(array $user): string
{
    if (!(bool)$user['acceso_concedido']) {
        return '<p class="notice warning">Tu cuenta está bloqueada, así que el progreso no se guarda en ella. Si crees que es un error, <a href="/contacto">escríbenos</a>.</p>';
    }
    $summary = progress_summary(progress_ids((int)$user['id']));
    $done = array_sum(array_column($summary, 'hechos'));
    $total = array_sum(array_column($summary, 'total'));
    $fases = recovery_data()['fases'];
    $html = '<section class="my-progress"><div class="my-progress-head"><h2>Mi progreso</h2><span class="muted">' . $done . ' de ' . $total . ' ejercicios hechos</span></div>';
    if ($done === 0) {
        $html .= '<p class="muted">Aún no has marcado ningún ejercicio. Entra en una fase y pulsa <strong>Marcar como hecho</strong> al terminar cada uno.</p>';
    }
    $html .= '<ul class="progress-list">';
    foreach ($summary as $n => $p) {
        $state = $p['hechos'] === $p['total'] ? ' is-complete' : ($p['hechos'] ? ' in-progress' : '');
        $html .= '<li><a class="progress-row' . $state . '" href="/fase' . $n . '"><strong>Fase ' . $n . '</strong><span class="muted">' . e($fases[$n]['etapa']) . ' · ' . e($fases[$n]['semanas']) . '</span>'
            . progress_bar_html($p['hechos'], $p['total']) . '<span class="progress-count">' . $p['hechos'] . '/' . $p['total'] . '</span></a></li>';
    }
    return $html . '</ul></section>';
}

function privacy_page(): void
{
    print_section('Privacidad', '<p>Los datos de registro se usan para identificar la cuenta, guardar tu progreso y permitir la comunicación con la web.</p><ul><li>Los mensajes de contacto quedan guardados para poder responderlos y gestionarlos desde administración.</li><li>Si creas una cuenta, se guardan los ejercicios que marcas como hechos para que puedas seguir tu progreso. Sin cuenta, esa información se queda solo en tu navegador.</li><li>Puedes pedir la revisión o eliminación de tus datos usando el email de contacto de la web.</li></ul><p><a class="button" href="/cookies">Ver política de cookies</a></p>');
}

function cookies_page(): void
{
    print_section('Cookies', '<p>La web usa cookies técnicas de sesión para mantener el inicio de sesión y proteger los formularios. No se usan cookies publicitarias.</p><ul><li>Cookie de sesión: necesaria para entrar, cerrar sesión y enviar formularios.</li><li>Token de seguridad: ayuda a evitar envíos falsos de formularios.</li></ul><p><a class="button" href="/privacidad">Volver a privacidad</a></p>');
}

function pending_page(): void
{
    $config = site_config();
    $whatsappUrl = whatsapp_url($config);
    $email = trim((string)($config['email_contacto'] ?? ''));
    $user = current_user();
    $actions = '<ul class="actions">'
        . '<li><a href="/fases" class="button primary">Ver las fases</a></li>'
        . '<li><a href="/perfil" class="button">Mi perfil</a></li>';
    if ($email !== '') {
        $actions .= '<li><a href="mailto:' . e($email) . '" class="button">Email</a></li>';
    }
    if ($whatsappUrl !== '') {
        $actions .= '<li><a href="' . e($whatsappUrl) . '" target="_blank" rel="noopener" class="button">WhatsApp</a></li>';
    }
    $actions .= '</ul>';

    print_section(
        'Estado de la cuenta',
        '<p class="notice">Ya no hace falta aprobación: todo el contenido de la web es libre y las cuentas nuevas se activan al registrarse.</p>'
        . '<p>Si tu cuenta aparece como bloqueada en Mi perfil, usa el contacto de la web.</p>'
        . $actions
    );
}

function no_access_page(): void
{
    $user = current_user();
    $message = $user && !(bool)$user['acceso_concedido']
        ? 'Tu cuenta está bloqueada. Puedes seguir viendo toda la web, pero no guardar progreso en tu cuenta.'
        : 'No tienes permiso para ver esta zona.';

    status_page('Sin acceso', $message, [['/index', 'Volver al inicio'], ['/presentacion', 'Ver presentación'], ['/contacto', 'Contactar']]);
}

function maintenance_page(array $config): void
{
    status_page('Mantenimiento', (string)$config['mensaje_mantenimiento'], [['javascript:history.back()', 'Volver atrás'], ['/index', 'Ir al inicio']]);
}

function contact_page(): void
{
    $config = site_config();
    $user = current_user();
    $sent = flash('mensajeEnviado');
    $error = flash('mensajeError');
    ?><div id="main"><section><div class="inner">
    <header class="major"><h1>Contacto</h1><p>¿Dudas sobre el acceso, el contenido o algún problema con la web? Escríbenos.</p></header>
    <div class="contact-grid">
        <div>
            <?= $sent ? '<p class="notice success">' . e($sent) . '</p>' : '' ?>
            <?= $error ? '<p class="notice error">' . e($error) . '</p>' : '' ?>
            <?php if ($user): ?>
                <form method="post" action="/mensajes"><input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                    <div class="fields"><div class="field">
                        <label for="message">Mensaje</label>
                        <textarea id="message" name="message" rows="7" required minlength="10" maxlength="2000"></textarea>
                        <small>Te responderemos a <?= e($user['email']) ?>.</small>
                    </div></div>
                    <input type="hidden" name="website" value="">
                    <ul class="actions"><li><input type="submit" value="Enviar mensaje" class="primary"></li></ul>
                </form>
            <?php else: ?>
                <p>Para enviar un mensaje tienes que tener una cuenta.</p>
                <ul class="actions">
                    <li><a href="/registro" class="button primary">Regístrate</a></li>
                    <li><a href="/login" class="button">Inicia sesión</a></li>
                </ul>
            <?php endif; ?>
        </div>
        <?php if ($config['email_contacto'] || $config['whatsapp_contacto']): ?>
        <div class="contact-methods">
            <?php if ($config['email_contacto']): ?><div class="contact-method"><span class="icon solid fa-envelope" aria-hidden="true"></span><h3>Email</h3><a href="mailto:<?= e($config['email_contacto']) ?>"><?= e($config['email_contacto']) ?></a></div><?php endif; ?>
            <?php if ($config['whatsapp_contacto']): ?><div class="contact-method"><span class="icon brands fa-whatsapp" aria-hidden="true"></span><h3>WhatsApp</h3><a href="<?= e(whatsapp_url($config)) ?>" target="_blank" rel="noopener"><?= e($config['whatsapp_contacto']) ?></a></div><?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
    </div></section></div><?php
}

function render_admin(string $path): void
{
    if ($path === '/admin/usuarios/exportar') export_users();
    if ($path === '/admin/mensajes/exportar') export_messages();
    if ($path === '/admin/copias/descargar') export_backup();
    if ($path === '/admin/usuarios' || str_starts_with($path, '/admin/usuarios?')) render_admin_users();
    elseif ($path === '/admin/solicitudes') render_admin_pending_requests();
    elseif (preg_match('#^/admin/usuarios/(\d+)/editar$#', $path, $m)) render_admin_user_edit((int)$m[1]);
    elseif ($path === '/admin/mensajes') render_admin_messages();
    elseif ($path === '/admin/configuracion') render_admin_config();
    elseif ($path === '/admin/email') render_admin_email();
    elseif ($path === '/admin/mantenimiento') render_admin_maintenance();
    elseif ($path === '/admin/historial') render_admin_history();
    elseif ($path === '/admin/copias') render_admin_copies();
    else render_admin_panel();
}

function render_admin_panel(): void
{
    $pdo = db();
    $config = site_config();
    $stats = [
        ['usuarios', $pdo->query('SELECT COUNT(*) FROM usuarios')->fetchColumn(), '/admin/usuarios'],
        ['con progreso guardado', $pdo->query('SELECT COUNT(DISTINCT usuario_id) FROM progreso')->fetchColumn(), '/admin/usuarios'],
        ['mensajes sin leer', $pdo->query('SELECT COUNT(*) FROM mensajes WHERE leido=0 AND archivado=0')->fetchColumn(), '/admin/mensajes?estado=nuevo'],
        ['mensajes archivados', $pdo->query('SELECT COUNT(*) FROM mensajes WHERE archivado=1')->fetchColumn(), '/admin/mensajes?archivados=1'],
        ['ultima copia', $config['ultima_copia_descargada'] ?: 'pendiente', '/admin/copias'],
    ];
    render_layout('Panel admin', 'admin', function () use ($stats, $config) {
        echo '<div id="main" class="alt"><section><div class="inner"><header class="major"><h1>Panel de administración</h1></header>';
        echo notices();
        if ((bool)$config['mantenimiento_activo']) echo '<p class="notice maintenance-alert">Modo mantenimiento activo.</p>';
        echo '<div class="dashboard-grid">';
        foreach ($stats as $item) {
            [$label, $value, $href] = $item;
            $display = is_numeric($value) ? '(' . (int)$value . ')' : (string)$value;
            echo '<a class="dashboard-card" href="' . e($href) . '"><span><strong>' . e($display) . '</strong> ' . e($label) . '</span></a>';
        }
        echo '</div><div class="dashboard-actions-grid"> <a class="button dashboard-action-button" href="/admin/usuarios">Usuarios</a> <a class="button dashboard-action-button" href="/admin/mensajes">Mensajes</a> <a class="button dashboard-action-button" href="/admin/configuracion">Contacto</a> <a class="button dashboard-action-button" href="/admin/email">Email</a> <a class="button dashboard-action-button" href="/admin/mantenimiento">Mantenimiento</a> <a class="button dashboard-action-button" href="/admin/historial">Historial</a> <a class="button dashboard-action-button" href="/admin/copias">Copias</a></div></div></section></div>';
    });
}

function render_admin_pending_requests(): void
{
    $users = db()->query('SELECT * FROM usuarios WHERE acceso_concedido=0 ORDER BY creado_en DESC')->fetchAll();
    render_layout('Solicitudes', 'usuarios', function () use ($users) {
        echo '<div id="main" class="alt"><section><div class="inner"><header class="major"><h1>Cuentas bloqueadas</h1></header>' . notices() . admin_back_to_panel();
        echo '<table><thead><tr><th>Usuario</th><th>Motivo / notas</th><th>Fecha</th><th>Acciones</th></tr></thead><tbody>';
        foreach ($users as $u) {
            echo '<tr><td><strong>' . e($u['nombre'] . ' ' . $u['apellidos']) . '</strong><br><small>' . e($u['email']) . '</small><br>' . user_status_badges($u) . '</td><td>' . e((string)$u['observaciones']) . '</td><td>' . e((string)$u['creado_en']) . '</td><td><a class="button small" href="/admin/usuarios/' . (int)$u['id'] . '/editar">Editar</a> ' . admin_post_button('/admin/usuarios/' . (int)$u['id'] . '/conceder', 'Activar', '/admin/solicitudes') . ' ' . admin_post_button('/admin/usuarios/' . (int)$u['id'] . '/borrar', 'Borrar', '/admin/solicitudes') . '</td></tr>';
        }
        echo '</tbody></table></div></section></div>';
    });
}

function render_admin_users(): void
{
    $q = trim((string)($_GET['q'] ?? ''));
    $estado = trim((string)($_GET['estado'] ?? ''));
    $where = [];
    $params = [];
    if ($q !== '') {
        $where[] = '(nombre LIKE ? OR apellidos LIKE ? OR email LIKE ?)';
        $params = ["%$q%", "%$q%", "%$q%"];
    }
    if ($estado === 'pendientes') {
        $where[] = 'acceso_concedido=0';
    } elseif ($estado === 'aprobados') {
        $where[] = 'acceso_concedido=1';
    } elseif ($estado === 'admins') {
        $where[] = "role='ADMIN'";
    } elseif ($estado === 'sin-confirmar') {
        $where[] = 'email_verificado=0';
    }
    $sql = 'SELECT * FROM usuarios' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY creado_en DESC';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $users = $stmt->fetchAll();
    $valid = array_flip(assigned_video_ids());
    $doneBy = [];
    foreach (db()->query('SELECT usuario_id, video_id FROM progreso') as $row) {
        if (isset($valid[$row['video_id']])) $doneBy[(int)$row['usuario_id']] = ($doneBy[(int)$row['usuario_id']] ?? 0) + 1;
    }
    $totalVideos = count($valid);
    render_layout('Usuarios', 'usuarios', function () use ($users, $q, $estado, $doneBy, $totalVideos) {
        echo '<div id="main" class="alt"><section><div class="inner"><header class="major"><h1>Usuarios</h1></header>' . notices();
        echo '<ul class="actions"><li><a class="button" href="/admin">Volver al panel</a></li></ul>';
        echo '<form method="get" class="admin-filter-form"><input name="q" value="' . e($q) . '" placeholder="Buscar"><select name="estado"><option value="">Todos</option><option value="aprobados" ' . ($estado === 'aprobados' ? 'selected' : '') . '>Activas</option><option value="pendientes" ' . ($estado === 'pendientes' ? 'selected' : '') . '>Bloqueadas</option><option value="sin-confirmar" ' . ($estado === 'sin-confirmar' ? 'selected' : '') . '>Sin confirmar email</option><option value="admins" ' . ($estado === 'admins' ? 'selected' : '') . '>Admins</option></select><ul class="actions"><li><input class="primary" type="submit" value="Filtrar"></li><li><a class="button" href="/admin/usuarios">Limpiar</a></li><li><a class="button" href="/admin/usuarios/exportar?q=' . urlencode($q) . '">Exportar CSV</a></li></ul></form><table><thead><tr><th>Usuario</th><th>Rol</th><th>Estado</th><th>Progreso</th><th>Acciones</th></tr></thead><tbody>';
        foreach ($users as $u) {
            echo '<tr><td><strong>' . e($u['nombre'] . ' ' . $u['apellidos']) . '</strong><br><small>' . e($u['email']) . '</small></td><td>' . user_role_badge($u) . '</td><td>' . user_status_badges($u) . '</td><td class="nowrap">' . progress_bar_html($doneBy[(int)$u['id']] ?? 0, $totalVideos) . ' <small>' . ($doneBy[(int)$u['id']] ?? 0) . '/' . $totalVideos . '</small></td><td><a class="button small" href="/admin/usuarios/' . (int)$u['id'] . '/editar">Editar</a> ' . admin_post_button('/admin/usuarios/' . (int)$u['id'] . '/' . ((bool)$u['acceso_concedido'] ? 'revocar' : 'conceder'), (bool)$u['acceso_concedido'] ? 'Bloquear' : 'Activar') . ' ' . admin_post_button('/admin/usuarios/' . (int)$u['id'] . '/borrar', 'Borrar') . '</td></tr>';
        }
        echo '</tbody></table></div></section></div>';
    });
}

function render_admin_user_edit(int $id): void
{
    $u = find_user($id);
    if (!$u) redirect_to('/admin/usuarios');
    render_layout('Editar usuario', 'usuarios', function () use ($u) {
        echo '<div id="main" class="alt"><section><div class="inner"><header class="major"><h1>Editar usuario</h1></header>' . notices();
        echo '<form method="post" action="/admin/usuarios/' . (int)$u['id'] . '/editar"><input type="hidden" name="_csrf" value="' . csrf_token() . '"><div class="fields"><div class="field half"><label>Nombre</label><input name="nombre" value="' . e($u['nombre']) . '"></div><div class="field half"><label>Apellidos</label><input name="apellidos" value="' . e($u['apellidos']) . '"></div><div class="field"><label>Email</label><input name="email" value="' . e($u['email']) . '"></div><div class="field half"><label>Teléfono</label><input name="telefono" value="' . e($u['telefono']) . '"></div><div class="field half"><label>Rol</label><select name="role"><option ' . ($u['role'] === 'USER' ? 'selected' : '') . '>USER</option><option ' . ($u['role'] === 'ADMIN' ? 'selected' : '') . '>ADMIN</option></select></div><div class="field half"><input type="checkbox" id="acc" name="acceso_concedido" ' . ((bool)$u['acceso_concedido'] ? 'checked' : '') . '><label for="acc">Cuenta activa (guarda progreso)</label></div><div class="field half"><input type="checkbox" id="emailok" name="email_verificado" ' . (!isset($u['email_verificado']) || (bool)$u['email_verificado'] ? 'checked' : '') . '><label for="emailok">Email confirmado</label></div><div class="field"><label>Observaciones</label><textarea name="observaciones">' . e($u['observaciones']) . '</textarea></div><div class="field"><label>Nueva contraseña</label><input type="password" name="password_nueva"></div></div><ul class="actions"><li><input class="primary" type="submit" value="Guardar"></li><li><a class="button" href="/admin/usuarios">Volver a usuarios</a></li><li><a class="button" href="/admin">Volver al panel</a></li></ul></form>' . admin_user_progress_html($u) . '</div></section></div>';
    });
}

// Progreso de un usuario por fase (en la ficha de admin)
function admin_user_progress_html(array $u): string
{
    $done = progress_ids((int)$u['id']);
    $summary = progress_summary($done);
    $fases = recovery_data()['fases'];
    $html = '<section class="my-progress admin-progress"><div class="my-progress-head"><h2>Progreso</h2><span class="muted">' . count($done) . ' de ' . array_sum(array_column($summary, 'total')) . ' ejercicios hechos</span></div><ul class="progress-list">';
    foreach ($summary as $n => $p) {
        $state = $p['hechos'] === $p['total'] ? ' is-complete' : ($p['hechos'] ? ' in-progress' : '');
        $titles = array_column(array_filter(phase_videos($n), fn($v) => in_array($v['id'], $done, true)), 'titulo');
        $html .= '<li><div class="progress-row' . $state . '"><strong>Fase ' . $n . '</strong><span class="muted">' . e($fases[$n]['etapa']) . ' · ' . e($fases[$n]['semanas']) . '</span>'
            . progress_bar_html($p['hechos'], $p['total']) . '<span class="progress-count">' . $p['hechos'] . '/' . $p['total'] . '</span></div>';
        if ($titles) {
            $html .= '<details class="progress-detail"><summary>Ver ejercicios hechos</summary><ul>';
            foreach ($titles as $t) $html .= '<li>' . e($t) . '</li>';
            $html .= '</ul></details>';
        }
        $html .= '</li>';
    }
    return $html . '</ul></section>';
}

function render_admin_messages(): void
{
    $estadoFiltro = trim((string)($_GET['estado'] ?? ''));
    $busqueda = trim((string)($_GET['q'] ?? ''));
    $archivados = (string)($_GET['archivados'] ?? '') === '1';
    $where = [$archivados ? 'archivado=1' : 'archivado=0'];
    $params = [];

    if ($estadoFiltro === 'nuevo') {
        $where[] = 'leido=0';
    } elseif ($estadoFiltro === 'leido') {
        $where[] = 'leido=1 AND respondido=0';
    } elseif ($estadoFiltro === 'respondido') {
        $where[] = 'respondido=1';
    } elseif (in_array($estadoFiltro, ['importante', 'urgente'], true)) {
        $where[] = 'prioridad=?';
        $params[] = $estadoFiltro;
    }

    if ($busqueda !== '') {
        $where[] = '(nombre LIKE ? OR email LIKE ? OR mensaje LIKE ?)';
        $params[] = '%' . $busqueda . '%';
        $params[] = '%' . $busqueda . '%';
        $params[] = '%' . $busqueda . '%';
    }

    $sql = 'SELECT id, nombre, email, mensaje, leido, respondido, creado_en, archivado, prioridad FROM mensajes WHERE ' . implode(' AND ', $where) . " ORDER BY FIELD(prioridad, 'urgente', 'importante', 'normal'), creado_en DESC";
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $messages = $stmt->fetchAll();
    render_layout('Mensajes', 'mensajes', function () use ($messages, $archivados, $busqueda, $estadoFiltro) {
    ?>
    <div id="main" class="alt">
        <section>
            <div class="inner">
                <header class="major"><h1><?= $archivados ? 'Mensajes archivados' : 'Mensajes' ?></h1></header>
                <?= notices() ?>
                <form method="get" action="/admin/mensajes" class="admin-filter-form">
                    <input type="text" name="q" value="<?= e($busqueda) ?>" placeholder="Buscar">
                    <select name="estado">
                        <option value="" <?= $estadoFiltro === '' ? 'selected' : '' ?>>Todos</option>
                        <option value="nuevo" <?= $estadoFiltro === 'nuevo' ? 'selected' : '' ?>>No leídos</option>
                        <option value="leido" <?= $estadoFiltro === 'leido' ? 'selected' : '' ?>>Leídos</option>
                        <option value="respondido" <?= $estadoFiltro === 'respondido' ? 'selected' : '' ?>>Respondidos</option>
                        <option value="importante" <?= $estadoFiltro === 'importante' ? 'selected' : '' ?>>Importantes</option>
                        <option value="urgente" <?= $estadoFiltro === 'urgente' ? 'selected' : '' ?>>Urgentes</option>
                    </select>
                    <?php if ($archivados): ?>
                        <input type="hidden" name="archivados" value="1">
                    <?php endif; ?>
                    <ul class="actions">
                        <li><input type="submit" class="primary" value="Filtrar"></li>
                        <li><a class="button" href="<?= $archivados ? '/admin/mensajes' : '/admin/mensajes?archivados=1' ?>"><?= $archivados ? 'Ver activos' : 'Archivados' ?></a></li>
                    </ul>
                </form>
                <ul class="actions">
                    <li><a class="button" href="/admin">Volver al panel</a></li>
                    <li><a class="button" href="/admin/mensajes/exportar">Exportar CSV</a></li>
                </ul>
                <div class="table-wrap">
                <table>
                    <thead>
                    <tr><th>Contacto</th><th>Mensaje</th><th>Estado</th><th>Prioridad</th><th>Acciones</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($messages as $m): ?>
                        <?php
                        $estado = 'No leido';
                        if (!empty($m['respondido'])) {
                            $estado = 'Respondido';
                        } elseif (!empty($m['leido'])) {
                            $estado = 'Leido';
                        }
                        ?>
                        <tr>
                            <td>
                                <strong><?= e($m['nombre']) ?></strong><br>
                                <small><?= e($m['email']) ?></small><br>
                                <small><?= e($m['creado_en']) ?></small>
                            </td>
                            <td><?= e($m['mensaje']) ?></td>
                            <td><?= e($estado) ?></td>
                            <td><?= message_priority_badge($m) ?></td>
                            <td>
                                <?= reply_mail_link($m, 'personal') ?>
                                <?= reply_mail_link($m, 'pendiente') ?>
                                <?= reply_mail_link($m, 'info') ?>
                                <?php $returnTo = '/admin/mensajes' . ($archivados ? '?archivados=1' : ''); ?>
                                <?= admin_post_button('/admin/mensajes/' . (int)$m['id'] . '/prioridad-normal', 'Normal', $returnTo) ?>
                                <?= admin_post_button('/admin/mensajes/' . (int)$m['id'] . '/prioridad-importante', 'Importante', $returnTo) ?>
                                <?= admin_post_button('/admin/mensajes/' . (int)$m['id'] . '/prioridad-urgente', 'Urgente', $returnTo) ?>
                                <?php if (empty($m['leido'])): ?>
                                    <?= admin_post_button('/admin/mensajes/' . (int)$m['id'] . '/leido', 'Marcar leido', $returnTo) ?>
                                <?php else: ?>
                                    <?= admin_post_button('/admin/mensajes/' . (int)$m['id'] . '/no-leido', 'Marcar no leido', $returnTo) ?>
                                <?php endif; ?>
                                <?php if (!empty($m['respondido'])): ?>
                                    <?= admin_post_button('/admin/mensajes/' . (int)$m['id'] . '/no-respondido', 'Quitar respondido', $returnTo) ?>
                                <?php else: ?>
                                    <?= admin_post_button('/admin/mensajes/' . (int)$m['id'] . '/respondido', 'Respondido', $returnTo) ?>
                                <?php endif; ?>
                                <?php if ($archivados): ?>
                                    <?= admin_post_button('/admin/mensajes/' . (int)$m['id'] . '/restaurar', 'Restaurar', $returnTo) ?>
                                    <?= admin_post_button('/admin/mensajes/' . (int)$m['id'] . '/borrar', 'Borrar', $returnTo) ?>
                                <?php else: ?>
                                    <?= admin_post_button('/admin/mensajes/' . (int)$m['id'] . '/archivar', 'Archivar', $returnTo) ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            </div>
        </section>
    </div>
    <?php
    });
}

function render_admin_config(): void
{
    $c = site_config();
    render_layout('Contacto', 'configuracion', fn() => print_section('Contacto', notices() . admin_back_to_panel() . '<form method="post" action="/admin/configuracion"><input type="hidden" name="_csrf" value="' . csrf_token() . '"><div class="fields"><div class="field"><label>Email de contacto</label><input name="email_contacto" value="' . e($c['email_contacto']) . '"></div><div class="field"><label>Dirección</label><input name="direccion_contacto" value="' . e($c['direccion_contacto']) . '"></div><div class="field"><label>WhatsApp</label><input name="whatsapp_contacto" value="' . e($c['whatsapp_contacto']) . '"></div></div><input class="primary" type="submit" value="Guardar"></form>'));
}

function render_admin_email(): void
{
    $hasBrevo = env_value('BREVO_API_KEY', DEFAULT_BREVO_API_KEY) !== '';
    $from = app_email_from();
    $html = admin_back_to_panel();
    $html .= '<p class="notice ' . ($hasBrevo ? 'success' : 'maintenance-alert') . '">' . ($hasBrevo ? 'Brevo está configurado. La web intentará enviar los correos por Brevo.' : 'Brevo no está configurado todavía. La web usará el metodo antiguo y puede fallar en InfinityFree.') . '</p>';
    $html .= '<div class="status-panel"><article><strong>Remitente</strong>' . e($from) . '</article><article><strong>Metodo</strong>' . ($hasBrevo ? 'Brevo API' : 'PHP mail') . '</article></div>';
    $html .= '<form method="post" action="/admin/email/probar"><input type="hidden" name="_csrf" value="' . csrf_token() . '"><div class="fields"><div class="field"><label>Email para prueba</label><input type="email" name="email_prueba" value="' . e(admin_notification_email()) . '" required></div></div><ul class="actions"><li><input class="primary" type="submit" value="Enviar correo de prueba"></li></ul></form>';
    $html .= '<p>Para activar Brevo, rellena en <code>app/bootstrap.php</code> los valores <code>DEFAULT_BREVO_API_KEY</code> y <code>DEFAULT_MAIL_FROM_EMAIL</code>.</p>';
    render_layout('Email', 'email', fn() => print_section('Email', $html));
}

function render_admin_maintenance(): void
{
    $c = site_config();
    $html = admin_back_to_panel();
    $html .= '<p>Estado actual: <strong>' . ((bool)$c['mantenimiento_activo'] ? 'Activo' : 'Inactivo') . '</strong></p>';
    $html .= admin_post_button('/admin/mantenimiento/cambiar', (bool)$c['mantenimiento_activo'] ? 'Desactivar' : 'Activar');
    $html .= '<form method="post" action="/admin/mantenimiento/guardar"><input type="hidden" name="_csrf" value="' . csrf_token() . '"><label>Mensaje</label><textarea name="mensaje_mantenimiento">' . e($c['mensaje_mantenimiento']) . '</textarea><br><input class="primary" type="submit" value="Guardar mensaje"></form>';
    $html .= '<div class="maintenance-preview"><h2>Vista previa</h2><p class="notice">' . e($c['mensaje_mantenimiento']) . '</p><ul class="actions"><li><a class="button primary" href="#">Volver atrás</a></li><li><a class="button" href="/index">Ir al inicio</a></li></ul></div>';
    render_layout('Mantenimiento', 'mantenimiento-admin', fn() => print_section('Mantenimiento', notices() . $html));
}

function render_admin_history(): void
{
    $q = trim((string)($_GET['q'] ?? ''));
    $where = '';
    $params = [];
    if ($q !== '') {
        $where = ' WHERE admin_email LIKE ? OR accion LIKE ? OR detalle LIKE ?';
        $params = ["%$q%", "%$q%", "%$q%"];
    }
    $stmt = db()->prepare('SELECT * FROM historial_admin' . $where . ' ORDER BY creado_en DESC LIMIT 100');
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    render_layout('Historial', 'historial', function () use ($rows, $q) {
        echo '<div id="main" class="alt"><section><div class="inner"><header class="major"><h1>Historial</h1></header>' . admin_back_to_panel();
        echo '<form method="get" class="admin-filter-form"><input name="q" value="' . e($q) . '" placeholder="Filtrar por accion, admin o detalle"><ul class="actions"><li><input class="primary" type="submit" value="Filtrar"></li><li><a class="button" href="/admin/historial">Limpiar</a></li></ul></form><table><tbody>';
        foreach ($rows as $r) echo '<tr><td>' . e($r['creado_en']) . '</td><td>' . e($r['admin_email']) . '</td><td>' . e($r['accion']) . '</td><td>' . e($r['detalle']) . '</td></tr>';
        echo '</tbody></table></div></section></div>';
    });
}

function render_admin_copies(): void
{
    $last = site_config()['ultima_copia_descargada'] ?? null;
    $html = admin_back_to_panel();
    $html .= '<p>Descarga una copia SQL de usuarios, mensajes, configuración e historial.</p>';
    $oldBackup = !$last || strtotime((string)$last) < strtotime('-7 days');
    $html .= '<p class="notice ' . ($oldBackup ? 'maintenance-alert' : 'success') . '">Última copia descargada: <strong>' . e($last ?: 'todavía ninguna') . '</strong>' . ($oldBackup ? '. Conviene descargar una copia nueva.' : '') . '</p>';
    $html .= '<p><a class="button primary" href="/admin/copias/descargar">Descargar copia SQL</a></p>';
    $html .= '<p>Guarda este archivo fuera del hosting. Si algo falla, sera tu forma rapida de recuperar datos.</p>';
    render_layout('Copias', 'copias', fn() => print_section('Copias de seguridad', $html));
}

function admin_back_to_panel(): string
{
    return '<ul class="actions"><li><a class="button" href="/admin">Volver al panel</a></li></ul>';
}

function export_users(): never
{
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="usuarios.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['fecha','nombre','apellidos','email','telefono','rol','acceso','email_confirmado','observaciones']);
    foreach (db()->query('SELECT * FROM usuarios ORDER BY creado_en DESC') as $u) fputcsv($out, [$u['creado_en'],$u['nombre'],$u['apellidos'],$u['email'],$u['telefono'],$u['role'],(bool)$u['acceso_concedido']?'activa':'bloqueada',(!isset($u['email_verificado']) || (bool)$u['email_verificado'])?'true':'false',$u['observaciones']]);
    exit;
}

function export_messages(): never
{
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="mensajes.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['fecha','nombre','email','estado','prioridad','archivado','mensaje']);
    foreach (db()->query('SELECT * FROM mensajes ORDER BY creado_en DESC') as $m) fputcsv($out, [$m['creado_en'],$m['nombre'],$m['email'],$m['respondido']?'respondido':($m['leido']?'leido':'nuevo'),$m['prioridad'] ?? 'normal',$m['archivado'] ? 'true' : 'false',$m['mensaje']]);
    exit;
}

function export_backup(): never
{
    header('Content-Type: application/sql; charset=UTF-8');
    header('Content-Disposition: attachment; filename="backup_webprueba_' . date('Ymd_Hi') . '.sql"');
    foreach (['usuarios','mensajes','configuracion_web','historial_admin'] as $table) {
        echo "DELETE FROM `{$table}`;\n";
        foreach (db()->query("SELECT * FROM `{$table}`") as $row) {
            $cols = array_keys($row);
            $vals = array_map(fn($v) => $v === null ? 'NULL' : db()->quote((string)$v), array_values($row));
            echo 'INSERT INTO `' . $table . '` (`' . implode('`,`', $cols) . '`) VALUES (' . implode(',', $vals) . ");\n";
        }
        echo "\n";
    }
    db()->prepare('UPDATE configuracion_web SET ultima_copia_descargada=? ORDER BY id LIMIT 1')->execute([madrid_now()]);
    admin_log('Descargar copia', 'backup SQL');
    exit;
}

function find_user(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM usuarios WHERE id=?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function count_admins(bool $onlyActive): int
{
    return (int)db()->query("SELECT COUNT(*) FROM usuarios WHERE role='ADMIN'" . ($onlyActive ? ' AND acceso_concedido=1' : ''))->fetchColumn();
}

function admin_post_button(string $action, string $label, string $returnTo = '/admin/mensajes'): string
{
    $confirm = str_contains(strtolower($label), 'borrar') ? ' onsubmit="return confirm(\'Esto se borrara de la base de datos. Continuar?\')"' : '';
    return '<form method="post" action="' . e($action) . '" style="display:inline"' . $confirm . '><input type="hidden" name="_csrf" value="' . csrf_token() . '"><input type="hidden" name="_return" value="' . e($returnTo) . '"><input class="small" type="submit" value="' . e($label) . '"></form>';
}

function reply_mail_link(array $message, string $template = 'personal'): string
{
    $subject = 'Respuesta a tu mensaje en ' . APP_NAME;
    $intro = match ($template) {
        'pendiente' => "Hola " . ($message['nombre'] ?? '') . ",\n\nTu solicitud está pendiente de revisión. Te avisaremos cuando el acceso esté aprobado.",
        'info' => "Hola " . ($message['nombre'] ?? '') . ",\n\nNecesitamos un poco más de información para revisar tu caso. Puedes responder a este correo con los detalles.",
        default => "Hola " . ($message['nombre'] ?? '') . ",\n\n",
    };
    $label = match ($template) {
        'pendiente' => 'Resp. pendiente',
        'info' => 'Pedir info',
        default => 'Responder',
    };
    $body = $intro . "\n\n--- Mensaje original ---\n" . ($message['mensaje'] ?? '');
    $href = 'https://mail.google.com/mail/?view=cm&fs=1'
        . '&to=' . rawurlencode((string)($message['email'] ?? ''))
        . '&su=' . rawurlencode($subject)
        . '&body=' . rawurlencode($body);
    return '<a class="button small ' . ($template === 'personal' ? 'primary' : '') . '" href="' . e($href) . '" target="_blank" rel="noopener">' . e($label) . '</a>';
}

function message_status_badge(array $message): string
{
    if ((bool)$message['respondido']) {
        return '<span class="status approved">Respondido</span>';
    }
    if ((bool)$message['leido']) {
        return '<span class="status approved">Leído</span>';
    }
    return '<span class="status pending">No leido</span>';
}

function message_priority_badge(array $message): string
{
    $priority = (string)($message['prioridad'] ?? 'normal');
    return match ($priority) {
        'urgente' => '<span class="status pending">Urgente</span>',
        'importante' => '<span class="status warning">Importante</span>',
        default => '<span class="status">Normal</span>',
    };
}

function user_message_history(array $user): string
{
    $stmt = db()->prepare('SELECT mensaje, leido, respondido, prioridad, creado_en FROM mensajes WHERE LOWER(email)=LOWER(?) ORDER BY creado_en DESC LIMIT 5');
    $stmt->execute([$user['email']]);
    $messages = $stmt->fetchAll();
    $html = '<div class="user-history"><h2>Mis mensajes</h2>';
    if (!$messages) {
        return $html . '<p>Todavia no has enviado mensajes.</p></div>';
    }
    $html .= '<table><thead><tr><th>Fecha</th><th>Estado</th><th>Mensaje</th></tr></thead><tbody>';
    foreach ($messages as $m) {
        $state = !empty($m['respondido']) ? 'Respondido' : (!empty($m['leido']) ? 'Leido' : 'Recibido');
        $html .= '<tr><td>' . e((string)$m['creado_en']) . '</td><td>' . e($state) . '</td><td>' . e(short_text((string)$m['mensaje'], 140)) . '</td></tr>';
    }
    return $html . '</tbody></table></div>';
}

function create_internal_admin_message(string $title, string $email, string $message): void
{
    try {
        $stmt = db()->prepare('INSERT INTO mensajes (nombre, email, mensaje, creado_en) VALUES (?, ?, ?, ?)');
        $stmt->execute([$title, valid_email($email) ? $email : admin_notification_email(), $message, madrid_now()]);
    } catch (Throwable $e) {
        // Si falla el aviso interno, no bloqueamos al usuario.
    }
}

function user_status_badges(array $user): string
{
    $badges = [];
    $badges[] = (bool)$user['acceso_concedido'] ? '<span class="status approved">Activa</span>' : '<span class="status pending">Bloqueada</span>';
    $badges[] = (!isset($user['email_verificado']) || (bool)$user['email_verificado']) ? '<span class="status approved">Email ok</span>' : '<span class="status warning">Email sin confirmar</span>';
    return implode(' ', $badges);
}

function user_role_badge(array $user): string
{
    return $user['role'] === 'ADMIN' ? '<span class="status admin">Admin</span>' : '<span class="status">Usuario</span>';
}

function null_or_text(string $value): ?string
{
    return $value === '' ? null : $value;
}

function short_text(string $text, int $limit): string
{
    return strlen($text) > $limit ? substr($text, 0, $limit - 3) . '...' : $text;
}

function strong_password(string $password): bool
{
    return strlen($password) >= 8 && preg_match('/[A-Za-z]/', $password) && preg_match('/[0-9]/', $password);
}

function too_many_login_attempts(): bool
{
    $attempts = $_SESSION['login_attempts'] ?? ['count' => 0, 'first' => time()];
    if (time() - (int)$attempts['first'] > 600) {
        $_SESSION['login_attempts'] = ['count' => 0, 'first' => time()];
        return false;
    }
    return (int)$attempts['count'] >= 6;
}

function register_failed_login(): void
{
    $attempts = $_SESSION['login_attempts'] ?? ['count' => 0, 'first' => time()];
    if (time() - (int)$attempts['first'] > 600) {
        $attempts = ['count' => 0, 'first' => time()];
    }
    $attempts['count'] = (int)$attempts['count'] + 1;
    $_SESSION['login_attempts'] = $attempts;
}

function reset_login_attempts(): void
{
    unset($_SESSION['login_attempts']);
}

function notices(): string
{
    $success = flash('success');
    $error = flash('error');
    return ($success ? '<p class="notice success">' . e($success) . '</p>' : '') . ($error ? '<p class="notice error">' . e($error) . '</p>' : '');
}
