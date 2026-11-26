<?php
/** Términos y condiciones de uso (requerido por RF01). */
require __DIR__ . '/includes/bootstrap.php';
$titulo = 'Términos y condiciones';
require __DIR__ . '/includes/header.php';
?>
<div class="max-w-3xl mx-auto py-10 px-4">
    <article class="tarjeta p-8 legal">
        <h1 class="text-2xl font-bold text-gray-900">Términos y condiciones de uso</h1>
        <p class="text-sm text-gray-500">Última actualización: noviembre de 2026</p>

        <p>Troqly es un proyecto escolar del Tecnológico Nacional de México, Campus Querétaro, que permite intercambiar artículos de segunda mano sin dinero. Al crear una cuenta aceptas estas condiciones.</p>

        <h2>1. Qué hace Troqly</h2>
        <p>Troqly ofrece un espacio para publicar artículos, buscarlos, conversar por un chat interno y registrar propuestas de trueque. Troqly no compra, vende ni resguarda artículos y no cobra comisiones.</p>

        <h2>2. Tu cuenta</h2>
        <ul>
            <li>Debes dar datos verdaderos y mantener tu contraseña en secreto.</li>
            <li>Eres responsable de lo que se haga con tu cuenta.</li>
            <li>Puedes activar la verificación en dos pasos desde tu perfil para protegerla mejor.</li>
        </ul>

        <h2>3. Qué no se puede publicar</h2>
        <ul>
            <li>Artículos ilícitos, peligrosos o restringidos por la ley (armas, sustancias, medicamentos controlados, artículos robados, etc.).</li>
            <li>Contenido ofensivo, discriminatorio, engañoso o que infrinja derechos de terceros.</li>
            <li>Publicaciones repetidas o que no correspondan a un artículo real.</li>
        </ul>
        <p>Cualquier persona puede reportar una publicación. El administrador puede ocultarla o eliminarla y suspender cuentas que incumplan estas reglas.</p>

        <h2>4. Los trueques</h2>
        <ul>
            <li>Los trueques se acuerdan y se cumplen bajo responsabilidad de las personas que participan.</li>
            <li>Troqly no garantiza la entrega, el estado ni la autenticidad de los artículos, ni actúa como intermediario legal o logístico.</li>
            <li>Recomendamos acordar la entrega en lugares públicos y revisar el artículo antes de cambiarlo.</li>
        </ul>

        <h2>5. Privacidad</h2>
        <p>El tratamiento de tus datos se explica en el <a href="privacidad.php" class="enlace">aviso de privacidad</a>. Tu correo y tu teléfono nunca se muestran a otros usuarios.</p>

        <h2>6. Cambios y disponibilidad</h2>
        <p>Por ser un proyecto escolar, el servicio puede no estar disponible fuera de las demostraciones y estas condiciones pueden cambiar. Los cambios se publicarán en esta página.</p>
    </article>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
