<?php
/** RF18 - Segundo paso del inicio de sesión con código de la aplicación de autenticación. */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/totp.php';
require __DIR__ . '/includes/correo.php';

$idPendiente = $_SESSION['2fa_usuario'] ?? null;
if (!$idPendiente || time() - ($_SESSION['2fa_inicio'] ?? 0) > 300) {
    unset($_SESSION['2fa_usuario'], $_SESSION['2fa_inicio'], $_SESSION['2fa_fallos']);
    flash('info', 'Vuelve a escribir tu correo y contraseña.');
    redirigir('login.php');
}

$error = '';
if (es_post()) {
    csrf_verificar();
    if (isset($_POST['cancelar'])) {
        unset($_SESSION['2fa_usuario'], $_SESSION['2fa_inicio'], $_SESSION['2fa_fallos']);
        redirigir('login.php');
    }
    $codigo = preg_replace('/\D/', '', texto_post('codigo'));
    $stmt = $pdo->prepare('SELECT id, nombre, activo, secreto_2fa, ultimo_paso_2fa, usa_2fa FROM usuarios WHERE id = ?');
    $stmt->execute([$idPendiente]);
    $usuario = $stmt->fetch();
    $secreto = ($usuario && $usuario['secreto_2fa']) ? descifrar_secreto($usuario['secreto_2fa']) : null;
    $ultimo = $usuario && $usuario['ultimo_paso_2fa'] !== null ? (int)$usuario['ultimo_paso_2fa'] : null;

    $paso = ($usuario && (int)$usuario['activo'] === 1 && $secreto) ? totp_verificar($secreto, $codigo, $ultimo) : null;
    if ($paso !== null) {
        $pdo->prepare('UPDATE usuarios SET ultimo_paso_2fa = ? WHERE id = ?')->execute([$paso, $usuario['id']]);
        $volver = destino_seguro($_SESSION['2fa_volver'] ?? null);
        iniciar_sesion($usuario);
        redirigir($volver);
    }

    $_SESSION['2fa_fallos'] = ($_SESSION['2fa_fallos'] ?? 0) + 1;
    registrar_evento('2fa_fallido', ['fallos' => $_SESSION['2fa_fallos']], (int)$idPendiente);
    if ($_SESSION['2fa_fallos'] >= 5) {
        $hasta = ahora(900);
        $pdo->prepare('UPDATE usuarios SET intentos_fallidos = 0, bloqueado_hasta = ? WHERE id = ?')->execute([$hasta, $idPendiente]);
        registrar_evento('cuenta_bloqueada', ['motivo' => '2fa'], (int)$idPendiente);
        avisar_bloqueo_por_correo((int)$idPendiente, $hasta, 'código de verificación (2FA)');
        $correo = $pdo->prepare('SELECT email FROM usuarios WHERE id = ?');
        $correo->execute([$idPendiente]);
        $_SESSION['login_bloqueado'] = (string)$correo->fetchColumn();
        unset($_SESSION['2fa_usuario'], $_SESSION['2fa_inicio'], $_SESSION['2fa_fallos']);
        flash('error', 'Por seguridad bloqueamos tu cuenta durante 15 minutos después de 5 códigos incorrectos.');
        redirigir('login.php');
    }
    $error = 'El código no es válido o ya caducó. Escribe el código que muestra tu aplicación ahora.';
}

$titulo = 'Verificación en dos pasos';
require __DIR__ . '/includes/header.php';
?>
<div class="max-w-md mx-auto px-4 py-12">
    <div class="tarjeta p-8">
        <img src="assets/img/logo-troqly.png" alt="Troqly · Intercambia, negocia y conecta" width="160" height="179" class="logo-acceso">
        <h1 class="text-2xl font-bold text-gray-900 mb-2 text-center">Verificación en dos pasos</h1>
        <p class="text-sm text-gray-600 text-center mb-6">Abre tu aplicación de autenticación y escribe el código de 6 dígitos de Troqly.</p>
        <?php if ($error): ?><div class="alerta alerta-error mb-4" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" class="space-y-4">
            <?= csrf_campo() ?>
            <div>
                <label for="codigo" class="etiqueta">Código</label>
                <input id="codigo" name="codigo" required inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="one-time-code" class="campo text-center text-2xl" autofocus>
            </div>
            <button type="submit" class="btn btn-primario w-full">Verificar</button>
        </form>
        <form method="post" class="mt-3 text-center">
            <?= csrf_campo() ?>
            <button type="submit" name="cancelar" value="1" class="text-sm text-gray-500 hover:text-gray-900">Cancelar</button>
        </form>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
