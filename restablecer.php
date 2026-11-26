<?php
/** RF20 - Crear una nueva contraseña con el enlace de un solo uso. */
require __DIR__ . '/includes/bootstrap.php';

$token = $_GET['token'] ?? $_POST['token'] ?? '';
$token = (is_string($token) && preg_match('/^[a-f0-9]{64}$/', $token)) ? $token : '';

function buscar_token(PDO $pdo, string $token): ?array
{
    if ($token === '') {
        return null;
    }
    $stmt = $pdo->prepare('SELECT id, usuario_id FROM tokens_recuperacion WHERE token_hash = ? AND usado = 0 AND expira > ?');
    $stmt->execute([hash('sha256', $token), ahora()]);
    return $stmt->fetch() ?: null;
}

$registro = buscar_token($pdo, $token);
$errores = [];

if ($registro && es_post()) {
    csrf_verificar();
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirmar = is_string($_POST['confirmar'] ?? null) ? $_POST['confirmar'] : '';
    if ($e = error_password($password)) {
        $errores['password'] = $e;
    } elseif (!hash_equals($password, $confirmar)) {
        $errores['confirmar'] = 'Las contraseñas no coinciden.';
    }
    if (!$errores) {
        $pdo->beginTransaction();
        $marcar = $pdo->prepare('UPDATE tokens_recuperacion SET usado = 1 WHERE id = ? AND usado = 0');
        $marcar->execute([$registro['id']]);
        if ($marcar->rowCount() !== 1) {
            $pdo->rollBack();
            $registro = null;
        } else {
            $pdo->prepare('UPDATE usuarios SET password = ?, intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id = ?')
                ->execute([password_hash($password, PASSWORD_BCRYPT), $registro['usuario_id']]);
            $pdo->prepare('UPDATE tokens_recuperacion SET usado = 1 WHERE usuario_id = ?')->execute([$registro['usuario_id']]);
            $pdo->commit();
            // Inicia la espera de 1 día antes de poder volver a usar la recuperación (ver recuperar.php).
            limite_registrar('restablecido:' . $registro['usuario_id']);
            registrar_evento('password_cambiado', ['via' => 'recuperacion'], (int)$registro['usuario_id']);
            flash('exito', 'Listo, tu contraseña cambió. Ya puedes iniciar sesión.');
            redirigir('login.php');
        }
    }
}

$titulo = 'Nueva contraseña';
require __DIR__ . '/includes/header.php';
?>
<div class="max-w-md mx-auto px-4 py-12">
    <div class="tarjeta p-8">
        <img src="assets/img/logo-troqly.png" alt="Troqly · Intercambia, negocia y conecta" width="160" height="179" class="logo-acceso">
        <h1 class="text-2xl font-bold text-gray-900 mb-6 text-center">Crea una nueva contraseña</h1>
        <?php if (!$registro): ?>
            <div class="alerta alerta-error" role="alert">El enlace no es válido, ya se usó o ya venció. Pide uno nuevo.</div>
            <p class="mt-4 text-center text-sm"><a href="recuperar.php" class="enlace">Pedir un nuevo enlace</a></p>
        <?php else: ?>
            <form method="post" class="space-y-4" novalidate>
                <?= csrf_campo() ?>
                <input type="hidden" name="token" value="<?= e($token) ?>">
                <div>
                    <label for="password" class="etiqueta">Nueva contraseña</label>
                    <input id="password" type="password" name="password" required maxlength="72" autocomplete="new-password" class="campo" data-validar="password">
                    <ul class="reglas-password" data-reglas="password">
                        <li data-regla="largo">Al menos 8 caracteres</li>
                        <li data-regla="mayuscula">Una letra mayúscula</li>
                        <li data-regla="numero">Un número</li>
                    </ul>
                    <?php if (isset($errores['password'])): ?><p class="error-campo"><?= e($errores['password']) ?></p><?php endif; ?>
                </div>
                <div>
                    <label for="confirmar" class="etiqueta">Confirmar contraseña</label>
                    <input id="confirmar" type="password" name="confirmar" required maxlength="72" autocomplete="new-password" class="campo" data-validar="confirmar">
                    <p class="ayuda" data-ayuda="confirmar"></p>
                    <?php if (isset($errores['confirmar'])): ?><p class="error-campo"><?= e($errores['confirmar']) ?></p><?php endif; ?>
                </div>
                <button type="submit" class="btn btn-primario w-full">Guardar contraseña</button>
            </form>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
