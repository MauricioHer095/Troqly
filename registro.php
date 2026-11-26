<?php
/** RF01 - Registro de usuarios. */
require __DIR__ . '/includes/bootstrap.php';

if (usuario_actual()) {
    redirigir('index.php');
}

$errores = [];
$valores = ['nombre' => '', 'email' => '', 'telefono' => ''];

if (es_post()) {
    csrf_verificar();
    $valores['nombre'] = texto_post('nombre');
    $valores['email'] = strtolower(texto_post('email'));
    $valores['telefono'] = preg_replace('/\D/', '', texto_post('telefono'));
    $password = $_POST['password'] ?? '';
    $confirmar = $_POST['confirmar'] ?? '';
    $password = is_string($password) ? $password : '';
    $confirmar = is_string($confirmar) ? $confirmar : '';

    if (limite_alcanzado('registro:' . ip_cliente(), 10, 3600)) {
        $errores['general'] = 'Se crearon demasiadas cuentas desde tu red. Intenta más tarde.';
    }
    if (longitud($valores['nombre']) < 2 || longitud($valores['nombre']) > 100) {
        $errores['nombre'] = 'Escribe tu nombre (de 2 a 100 caracteres).';
    }
    if (!email_valido($valores['email'])) {
        $errores['email'] = 'Escribe un correo válido.';
    }
    if (!telefono_valido($valores['telefono'])) {
        $errores['telefono'] = 'El teléfono debe tener 10 dígitos.';
    }
    if ($e = error_password($password)) {
        $errores['password'] = $e;
    } elseif (!hash_equals($password, $confirmar)) {
        $errores['confirmar'] = 'Las contraseñas no coinciden.';
    }
    if (empty($_POST['terminos'])) {
        $errores['terminos'] = 'Debes aceptar los términos y condiciones y el aviso de privacidad.';
    }

    if (!$errores) {
        $existe = $pdo->prepare('SELECT 1 FROM usuarios WHERE email = ?');
        $existe->execute([$valores['email']]);
        if ($existe->fetchColumn()) {
            $errores['email'] = 'Ese correo ya está registrado. ¿Quieres iniciar sesión?';
        }
    }

    if (!$errores) {
        try {
            $pdo->prepare(
                'INSERT INTO usuarios (nombre, email, telefono, password, rol, activo, fecha_registro, terminos_aceptados, notificaciones)
                 VALUES (?, ?, ?, ?, ?, 1, ?, ?, 1)'
            )->execute([
                $valores['nombre'], $valores['email'], $valores['telefono'],
                password_hash($password, PASSWORD_BCRYPT), 'usuario', ahora(), ahora(),
            ]);
            limite_registrar('registro:' . ip_cliente());
            registrar_evento('registro', [], (int)$pdo->lastInsertId());
            flash('exito', '¡Cuenta creada! Ya puedes iniciar sesión.');
            redirigir('login.php');
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {
                $errores['email'] = 'Ese correo ya está registrado. ¿Quieres iniciar sesión?';
            } else {
                throw $ex;
            }
        }
    }
}

$titulo = 'Crear cuenta';
$sin_nav = false;
require __DIR__ . '/includes/header.php';
$error = fn(string $campo) => isset($errores[$campo]) ? '<p class="error-campo" id="error-' . $campo . '">' . e($errores[$campo]) . '</p>' : '';
?>
<div class="max-w-md mx-auto px-4 py-12">
    <div class="tarjeta p-8">
        <img src="assets/img/logo-troqly.png" alt="Troqly · Intercambia, negocia y conecta" width="160" height="179" class="logo-acceso">
        <h1 class="text-2xl font-bold text-gray-900 mb-2 text-center">Únete a Troqly</h1>
        <p class="text-sm text-gray-500 text-center mb-6">Los campos marcados con * son obligatorios.</p>
        <?php if (isset($errores['general'])): ?>
            <div class="alerta alerta-error mb-4"><?= e($errores['general']) ?></div>
        <?php endif; ?>

        <form method="post" class="space-y-4" novalidate data-formulario="registro">
            <?= csrf_campo() ?>
            <div>
                <label for="nombre" class="etiqueta">Nombre completo *</label>
                <input id="nombre" type="text" name="nombre" required maxlength="100" autocomplete="name" class="campo" value="<?= e($valores['nombre']) ?>">
                <?= $error('nombre') ?>
            </div>
            <div>
                <label for="email" class="etiqueta">Correo electrónico *</label>
                <input id="email" type="email" name="email" required maxlength="100" autocomplete="email" class="campo" data-validar="email" value="<?= e($valores['email']) ?>">
                <p class="ayuda" data-ayuda="email"></p>
                <?= $error('email') ?>
            </div>
            <div>
                <label for="telefono" class="etiqueta">Teléfono (10 dígitos) *</label>
                <input id="telefono" type="tel" name="telefono" required inputmode="numeric" maxlength="10" pattern="\d{10}" autocomplete="tel-national" class="campo" data-validar="telefono" value="<?= e($valores['telefono']) ?>">
                <p class="ayuda">Solo lo ves tú y el administrador; nunca se muestra a otros usuarios.</p>
                <?= $error('telefono') ?>
            </div>
            <div>
                <label for="password" class="etiqueta">Contraseña *</label>
                <input id="password" type="password" name="password" required maxlength="72" autocomplete="new-password" class="campo" data-validar="password">
                <ul class="reglas-password" data-reglas="password">
                    <li data-regla="largo">Al menos 8 caracteres</li>
                    <li data-regla="mayuscula">Una letra mayúscula</li>
                    <li data-regla="numero">Un número</li>
                </ul>
                <?= $error('password') ?>
            </div>
            <div>
                <label for="confirmar" class="etiqueta">Confirmar contraseña *</label>
                <input id="confirmar" type="password" name="confirmar" required maxlength="72" autocomplete="new-password" class="campo" data-validar="confirmar">
                <p class="ayuda" data-ayuda="confirmar"></p>
                <?= $error('confirmar') ?>
            </div>
            <div>
                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="terminos" value="1" required>
                    <span>Acepto los <a href="terminos.php" target="_blank" class="enlace">términos y condiciones</a> y el <a href="privacidad.php" target="_blank" class="enlace">aviso de privacidad</a>. *</span>
                </label>
                <?= $error('terminos') ?>
            </div>
            <button type="submit" class="btn btn-primario w-full">Crear cuenta</button>
        </form>
        <p class="mt-4 text-center text-sm text-gray-600">¿Ya tienes cuenta? <a href="login.php" class="enlace">Inicia sesión</a></p>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
