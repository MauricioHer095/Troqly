<?php
/** Aviso de privacidad (requerido por RF01 y RNF02). */
require __DIR__ . '/includes/bootstrap.php';
$titulo = 'Aviso de privacidad';
require __DIR__ . '/includes/header.php';
?>
<div class="max-w-3xl mx-auto py-10 px-4">
    <article class="tarjeta p-8 legal">
        <h1 class="text-2xl font-bold text-gray-900">Aviso de privacidad</h1>
        <p class="text-sm text-gray-500">Última actualización: noviembre de 2026</p>

        <p>El equipo del proyecto escolar Troqly (TecNM Campus Querétaro, Ingeniería en Sistemas Computacionales) es responsable del tratamiento de los datos personales que se recaban en esta plataforma.</p>

        <h2>Datos que recabamos</h2>
        <ul>
            <li>Nombre, correo electrónico y teléfono que escribes al registrarte.</li>
            <li>Tu contraseña, que se guarda transformada con un algoritmo irreversible (bcrypt); nadie puede leerla.</li>
            <li>Las publicaciones, fotos, mensajes del chat, propuestas y reportes que hagas.</li>
            <li>Datos técnicos de seguridad: dirección IP y fecha de inicios de sesión y de acciones sensibles.</li>
        </ul>

        <h2>Para qué los usamos</h2>
        <ul>
            <li>Crear y proteger tu cuenta, y permitirte publicar, chatear y proponer trueques.</li>
            <li>Recuperar tu contraseña cuando lo pidas (te enviamos un enlace a tu correo).</li>
            <li>Prevenir abusos, atender reportes y detectar accesos no autorizados.</li>
        </ul>

        <h2>Con quién se comparten</h2>
        <p>Tu correo y tu teléfono nunca se muestran a otros usuarios; la comunicación es solo por el chat. Las fotos se guardan en Cloudinary, un servicio externo de almacenamiento de imágenes. No vendemos ni compartimos tus datos con nadie más.</p>

        <h2>Tus derechos</h2>
        <p>Puedes consultar y corregir tu nombre y teléfono desde tu perfil. Para pedir que se cancele tu cuenta o se eliminen tus datos (derechos ARCO), contacta al administrador del proyecto.</p>

        <h2>Proyecto escolar</h2>
        <p>Esta plataforma se usa con fines académicos y de demostración. Te recomendamos no publicar información personal sensible.</p>
    </article>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
