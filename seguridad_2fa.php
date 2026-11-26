<?php
/** RF18 - Activar o desactivar la verificación en dos pasos (TOTP). */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/totp.php';

$u = requerir_login();
$error = '';

$stmt = $pdo->prepare('SELECT usa_2fa, password FROM usuarios WHERE id = ?');
$stmt->execute([$u['id']]);
$datos = $stmt->fetch();
$activo = (int)$datos['usa_2fa'] === 1;

if (es_post()) {
    csrf_verificar();
    $accion = texto_post('accion');

    if ($accion === 'activar' && !$activo) {
        $secreto = $_SESSION['2fa_secreto_nuevo'] ?? '';
        $paso = $secreto ? totp_verificar($secreto, preg_replace('/\D/', '', texto_post('codigo'))) : null;
        if ($paso === null) {
            $error = 'El código no coincide. Revisa que la hora de tu teléfono sea correcta y escribe el código actual.';
        } else {
            $pdo->prepare('UPDATE usuarios SET secreto_2fa = ?, usa_2fa = 1, ultimo_paso_2fa = ? WHERE id = ?')
                ->execute([cifrar_secreto($secreto), $paso, $u['id']]);
            unset($_SESSION['2fa_secreto_nuevo']);
            registrar_evento('2fa_activado', [], $u['id']);
            flash('exito', 'Activaste la verificación en dos pasos. Desde ahora te pediremos el código al entrar.');
            redirigir('perfil.php');
        }
    } elseif ($accion === 'desactivar' && $activo) {
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        if (!password_verify($password, $datos['password'])) {
            $error = 'La contraseña no es correcta.';
            registrar_evento('2fa_desactivar_fallido', [], $u['id']);
        } else {
            $pdo->prepare('UPDATE usuarios SET secreto_2fa = NULL, usa_2fa = 0, ultimo_paso_2fa = NULL WHERE id = ?')->execute([$u['id']]);
            registrar_evento('2fa_desactivado', [], $u['id']);
            flash('info', 'Desactivaste la verificación en dos pasos.');
            redirigir('perfil.php');
        }
    }
}

if (!$activo && empty($_SESSION['2fa_secreto_nuevo'])) {
    $_SESSION['2fa_secreto_nuevo'] = totp_nuevo_secreto();
}
$secretoNuevo = $_SESSION['2fa_secreto_nuevo'] ?? '';

$titulo = 'Verificación en dos pasos';
$activa = 'perfil';
$js_extra = ['assets/js/qr.js'];
require __DIR__ . '/includes/header.php';
?>
<div class="max-w-xl mx-auto px-4 py-10">
    <a href="perfil.php" class="enlace text-sm">← Volver a mi perfil</a>
    <div class="tarjeta p-8 mt-4">
        <h1 class="text-2xl font-bold text-gray-900 mb-2">Verificación en dos pasos</h1>
        <?php if ($error): ?><div class="alerta alerta-error my-4" role="alert"><?= e($error) ?></div><?php endif; ?>

        <?php if ($activo): ?>
            <p class="text-gray-600 mb-6"><span class="estado estado-aceptado">Activada</span> Al iniciar sesión te pedimos el código de tu aplicación de autenticación.</p>
            <form method="post" class="space-y-4">
                <?= csrf_campo() ?>
                <input type="hidden" name="accion" value="desactivar">
                <div>
                    <label for="password" class="etiqueta">Para desactivarla, escribe tu contraseña actual</label>
                    <input id="password" type="password" name="password" required autocomplete="current-password" class="campo">
                </div>
                <button type="submit" class="btn btn-peligro">Desactivar verificación en dos pasos</button>
            </form>
        <?php else: ?>
            <p class="text-gray-600 mb-4">Agrega una capa extra de protección: además de tu contraseña, te pediremos un código de 6 dígitos que genera una aplicación como Google Authenticator o Microsoft Authenticator.</p>
            <ol class="lista-pasos space-y-4">
                <li>
                    <p class="font-medium text-gray-900">Escanea este código con tu aplicación</p>
                    <div class="qr-caja" data-otpauth="<?= e(totp_uri($secretoNuevo, $u['email'])) ?>" aria-label="Código QR para la aplicación de autenticación"></div>
                    <p class="text-sm text-gray-600">¿No puedes escanearlo? Escribe esta clave en la aplicación:</p>
                    <p class="clave-2fa"><?= e(trim(chunk_split($secretoNuevo, 4, ' '))) ?></p>
                </li>
                <li>
                    <form method="post" class="space-y-3">
                        <?= csrf_campo() ?>
                        <input type="hidden" name="accion" value="activar">
                        <label for="codigo" class="font-medium text-gray-900 block">Escribe el código que muestra la aplicación</label>
                        <input id="codigo" name="codigo" required inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="one-time-code" class="campo text-center text-2xl">
                        <button type="submit" class="btn btn-primario w-full">Activar</button>
                    </form>
                </li>
            </ol>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
