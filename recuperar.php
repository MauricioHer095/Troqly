<?php
/** RF20 - Solicitar enlace de recuperación de contraseña. */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/correo.php';

const ESPERA_TRAS_CAMBIO = 86400; // 1 día entre cambios de contraseña por este método
const MENSAJE_RECUPERACION = 'Si el correo está registrado, te enviamos un enlace para crear una nueva contraseña. El enlace vence en 15 minutos.';

if (usuario_actual()) {
    redirigir('perfil.php');
}

$enviado = false;
$error = '';
if (es_post()) {
    csrf_verificar();
    $email = strtolower(texto_post('email'));
    if (!email_valido($email)) {
        $error = 'Escribe un correo válido.';
    } elseif (($espera = max(
        limite_segundos_restantes('recuperar_ip:' . ip_cliente(), 5, 900),
        limite_segundos_restantes('recuperar_email:' . hash('sha256', $email), 3, 900)
    )) > 0) {
        // El límite aplica igual a correos registrados y no registrados, así que avisarlo no revela si la cuenta existe.
        registrar_evento('recuperacion_limite', []);
        $minutos = (int)ceil($espera / 60);
        $error = 'Ya pediste varios enlaces de recuperación. Espera ' . $minutos . ($minutos === 1 ? ' minuto' : ' minutos')
            . ' antes de pedir otro (máximo 3 por correo cada 15 minutos).';
    } else {
        limite_registrar('recuperar_ip:' . ip_cliente());
        limite_registrar('recuperar_email:' . hash('sha256', $email));
        $stmt = $pdo->prepare('SELECT id, nombre FROM usuarios WHERE email = ? AND activo = 1');
        $stmt->execute([$email]);
        $usuario = $stmt->fetch();
        $espera = $usuario ? limite_segundos_restantes('restablecido:' . $usuario['id'], 1, ESPERA_TRAS_CAMBIO) : 0;
        if ($usuario && $espera > 0) {
            // Ya cambió su contraseña por este método en las últimas 24 horas: no se genera enlace.
            // En pantalla se muestra el mensaje de siempre (para no revelar que la cuenta existe)
            // y el dueño recibe un correo que le explica cuándo podrá volver a usarlo.
            $disponible = date('d/m/Y \a \l\a\s H:i', time() + $espera);
            $texto = "Hola {$usuario['nombre']}:\n\nRecibimos una solicitud para cambiar la contraseña de tu cuenta de Troqly.\n"
                . "Como ya la cambiaste con un enlace de recuperación en las últimas 24 horas, por seguridad no podemos enviarte otro todavía.\n"
                . "Podrás pedir uno nuevo a partir del $disponible.\n\n"
                . "Si no fuiste tú quien pidió este cambio, alguien podría conocer tu correo; tu contraseña no cambió.\n\nEquipo Troqly";
            $ok = enviar_correo($email, 'Aún no puedes recuperar tu contraseña de Troqly', $texto);
            registrar_evento('recuperacion_en_espera', ['correo_enviado' => $ok], (int)$usuario['id']);
        } elseif ($usuario) {
            $token = bin2hex(random_bytes(32));
            $pdo->prepare('INSERT INTO tokens_recuperacion (usuario_id, token_hash, expira, usado, fecha) VALUES (?, ?, ?, 0, ?)')
                ->execute([$usuario['id'], hash('sha256', $token), ahora(15 * 60), ahora()]);
            $enlace = rtrim(cfg('APP_URL', 'http://localhost/troqly'), '/') . '/restablecer.php?token=' . $token;
            $texto = "Hola {$usuario['nombre']}:\n\nRecibimos una solicitud para cambiar la contraseña de tu cuenta de Troqly.\n"
                . "Abre este enlace para crear una nueva (vence en 15 minutos y solo funciona una vez):\n\n$enlace\n\n"
                . "Si no fuiste tú, ignora este correo; tu contraseña no cambiará.\n\nEquipo Troqly";
            $ok = enviar_correo($email, 'Recupera tu contraseña de Troqly', $texto);
            registrar_evento('recuperacion_solicitada', ['correo_enviado' => $ok], (int)$usuario['id']);
        } else {
            registrar_evento('recuperacion_solicitada', ['cuenta' => 'inexistente']);
        }
        $enviado = true;
    }
}

$titulo = 'Recuperar contraseña';
require __DIR__ . '/includes/header.php';
?>
<div class="max-w-md mx-auto px-4 py-12">
    <div class="tarjeta p-8">
        <img src="assets/img/logo-troqly.png" alt="Troqly · Intercambia, negocia y conecta" width="160" height="179" class="logo-acceso">
        <h1 class="text-2xl font-bold text-gray-900 mb-2 text-center">Recuperar contraseña</h1>
        <?php if ($enviado): ?>
            <div class="alerta alerta-exito" role="status"><?= e(MENSAJE_RECUPERACION) ?></div>
            <p class="mt-4 text-center text-sm"><a href="login.php" class="enlace">Volver a iniciar sesión</a></p>
        <?php else: ?>
            <p class="text-sm text-gray-600 text-center mb-6">Escribe el correo de tu cuenta y te enviaremos un enlace para crear una nueva contraseña.</p>
            <?php if ($error): ?><div class="alerta alerta-error mb-4" role="alert"><?= e($error) ?></div><?php endif; ?>
            <form method="post" class="space-y-4">
                <?= csrf_campo() ?>
                <div>
                    <label for="email" class="etiqueta">Correo electrónico</label>
                    <input id="email" type="email" name="email" required maxlength="100" autocomplete="email" class="campo">
                </div>
                <button type="submit" class="btn btn-primario w-full">Enviar enlace</button>
            </form>
            <p class="mt-4 text-center text-sm"><a href="login.php" class="enlace">Volver a iniciar sesión</a></p>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
