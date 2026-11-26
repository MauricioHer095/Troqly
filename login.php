<?php
/** RF02 - Inicio de sesión · RF19 - Bloqueo por intentos fallidos · RF18 - paso a 2FA. */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/correo.php';

const INTENTOS_MAXIMOS = 5;
const MINUTOS_BLOQUEO = 15;

if (usuario_actual()) {
    redirigir('index.php');
}

/** Segundos que le quedan al bloqueo de esa cuenta, calculados con la hora del servidor (0 si no está bloqueada). */
function segundos_bloqueo(PDO $pdo, string $email): int
{
    if ($email === '') {
        return 0;
    }
    $s = $pdo->prepare('SELECT bloqueado_hasta FROM usuarios WHERE email = ?');
    $s->execute([$email]);
    $hasta = $s->fetchColumn();
    return $hasta ? max(0, strtotime($hasta) - time()) : 0;
}

$error = '';
$email = '';
$volver = destino_seguro($_GET['volver'] ?? $_POST['volver'] ?? null);

if (es_post()) {
    csrf_verificar();
    $email = strtolower(texto_post('email'));
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $claveIp = 'login_ip:' . ip_cliente();

    if (limite_alcanzado($claveIp, 30, 900)) {
        $error = 'Hay demasiados intentos desde tu red. Espera unos minutos e intenta de nuevo.';
        registrar_evento('login_limite_ip', []);
    } else {
        $stmt = $pdo->prepare('SELECT id, nombre, password, activo, intentos_fallidos, bloqueado_hasta, usa_2fa FROM usuarios WHERE email = ?');
        $stmt->execute([$email]);
        $usuario = $stmt->fetch();
        if (!$usuario) {
            // Mismo costo de tiempo exista o no la cuenta (evita adivinar correos por el tiempo de respuesta).
            password_verify($password, '$2y$10$i3q1hoPB0pSzPD6vSPC4XOL0HTXhb0b0M7fpUVUY9VhZlf5Ay85N2');
        }

        if ($usuario && $usuario['bloqueado_hasta'] !== null && $usuario['bloqueado_hasta'] > ahora()) {
            $minutos = max(1, (int)ceil((strtotime($usuario['bloqueado_hasta']) - time()) / 60));
            $error = "Por seguridad, tu cuenta está bloqueada temporalmente. Intenta de nuevo en $minutos minuto(s).";
            registrar_evento('login_cuenta_bloqueada', [], (int)$usuario['id']);
        } elseif ($usuario && password_verify($password, $usuario['password'])) {
            if ((int)$usuario['activo'] !== 1) {
                $error = 'Tu cuenta está suspendida. Contacta al administrador.';
                registrar_evento('login_cuenta_suspendida', [], (int)$usuario['id']);
            } else {
                $pdo->prepare('UPDATE usuarios SET intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id = ?')->execute([$usuario['id']]);
                if (password_needs_rehash($usuario['password'], PASSWORD_BCRYPT)) {
                    $pdo->prepare('UPDATE usuarios SET password = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_BCRYPT), $usuario['id']]);
                }
                if ((int)$usuario['usa_2fa'] === 1) {
                    session_regenerate_id(true);
                    $_SESSION['2fa_usuario'] = (int)$usuario['id'];
                    $_SESSION['2fa_inicio'] = time();
                    $_SESSION['2fa_fallos'] = 0;
                    $_SESSION['2fa_volver'] = $volver;
                    redirigir('login_2fa.php');
                }
                iniciar_sesion($usuario);
                redirigir($volver);
            }
        } else {
            limite_registrar($claveIp);
            $error = 'Correo o contraseña incorrectos.';
            if ($usuario) {
                $intentos = (int)$usuario['intentos_fallidos'] + 1;
                if ($intentos >= INTENTOS_MAXIMOS) {
                    $hasta = ahora(MINUTOS_BLOQUEO * 60);
                    $pdo->prepare('UPDATE usuarios SET intentos_fallidos = 0, bloqueado_hasta = ? WHERE id = ?')
                        ->execute([$hasta, $usuario['id']]);
                    avisar_bloqueo_por_correo((int)$usuario['id'], $hasta, 'inicio de sesión');
                    $error = 'Por seguridad bloqueamos tu cuenta durante ' . MINUTOS_BLOQUEO . ' minutos después de ' . INTENTOS_MAXIMOS . ' intentos fallidos.';
                    registrar_evento('cuenta_bloqueada', ['intentos' => $intentos], (int)$usuario['id']);
                } else {
                    $pdo->prepare('UPDATE usuarios SET intentos_fallidos = ? WHERE id = ?')->execute([$intentos, $usuario['id']]);
                    registrar_evento('login_fallido', ['intentos' => $intentos], (int)$usuario['id']);
                }
            } else {
                registrar_evento('login_fallido', ['cuenta' => 'inexistente', 'ref' => substr(hash('sha256', $email), 0, 12)]);
            }
        }
    }
}

// Bloqueo vigente: el formulario se desactiva con una cuenta regresiva. Se guarda en la sesión el
// correo bloqueado y el tiempo restante se vuelve a calcular desde la base en cada carga, así que
// recargar la página no salta el bloqueo.
if (es_post() && $email !== '' && segundos_bloqueo($pdo, $email) > 0) {
    $_SESSION['login_bloqueado'] = $email;
}
$emailBloqueado = is_string($_SESSION['login_bloqueado'] ?? null) ? $_SESSION['login_bloqueado'] : '';
$segundosBloqueo = segundos_bloqueo($pdo, $emailBloqueado);
if ($segundosBloqueo === 0) {
    unset($_SESSION['login_bloqueado']);
    $emailBloqueado = '';
} elseif ($email === '') {
    $email = $emailBloqueado;
}

$titulo = 'Iniciar sesión';
$js_extra = ['assets/js/login.js'];
require __DIR__ . '/includes/header.php';
?>
<div class="max-w-md mx-auto px-4 py-12">
    <div class="tarjeta p-8">
        <img src="assets/img/logo-troqly.png" alt="Troqly · Intercambia, negocia y conecta" width="160" height="179" class="logo-acceso">
        <h1 class="text-2xl font-bold text-gray-900 mb-6 text-center">Bienvenido de nuevo</h1>
        <?php if ($error && ($segundosBloqueo === 0 || $email !== $emailBloqueado)): ?>
            <div class="alerta alerta-error mb-4" role="alert"><?= e($error) ?></div>
        <?php endif; ?>
        <div class="alerta alerta-error mb-4 <?= $segundosBloqueo > 0 ? '' : 'hidden' ?>" id="aviso-bloqueo" role="status" aria-live="polite">
            Por seguridad, tu cuenta está bloqueada 15 minutos por 5 intentos fallidos (te enviamos un correo). Podrás intentar de nuevo en <strong id="cuenta-regresiva"><?= sprintf('%02d:%02d', intdiv($segundosBloqueo, 60), $segundosBloqueo % 60) ?></strong>.
        </div>
        <form method="post" class="space-y-4" id="formLogin" data-bloqueo-segundos="<?= $segundosBloqueo ?>" data-bloqueo-email="<?= e($emailBloqueado) ?>">
            <?= csrf_campo() ?>
            <input type="hidden" name="volver" value="<?= e($volver) ?>">
            <div>
                <label for="email" class="etiqueta">Correo electrónico</label>
                <input id="email" type="email" name="email" required maxlength="100" autocomplete="email" class="campo" value="<?= e($email) ?>">
            </div>
            <div>
                <label for="password" class="etiqueta">Contraseña</label>
                <input id="password" type="password" name="password" required maxlength="72" autocomplete="current-password" class="campo">
            </div>
            <button type="submit" class="btn btn-primario w-full" id="btnEntrar" <?= $segundosBloqueo > 0 ? 'disabled' : '' ?>>Entrar</button>
        </form>
        <div class="mt-4 text-center text-sm text-gray-600 space-y-2">
            <p><a href="recuperar.php" class="enlace">¿Olvidaste tu contraseña?</a></p>
            <p>¿No tienes cuenta? <a href="registro.php" class="enlace">Regístrate</a></p>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
