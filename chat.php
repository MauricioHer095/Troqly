<?php
/** RF09 / RF14 / RF15 / RF17 - Chat 1 a 1. La lógica del navegador está en assets/js/chat.js. */
require __DIR__ . '/includes/bootstrap.php';

$u = requerir_login();
$abrir = entero($_GET['usuario_id_destinatario'] ?? 0);

$titulo = 'Chat';
$activa = 'chat';
$css_extra = ['assets/css/chat.css'];
$js_extra = ['https://upload-widget.cloudinary.com/global/all.js', 'assets/js/chat.js'];
$sin_pie = true;
require __DIR__ . '/includes/header.php';
?>
<div class="chat-container" id="chat"
     data-abrir="<?= $abrir > 0 && $abrir !== $u['id'] ? $abrir : 0 ?>"
     data-cloud="<?= e(cfg('CLOUDINARY_CLOUD')) ?>"
     data-preset="<?= e(cfg('CLOUDINARY_PRESET_CHAT')) ?>">

    <aside class="chat-sidebar" id="chat-sidebar" aria-label="Conversaciones">
        <div class="chat-sidebar-cabecera">
            <h1 class="text-sm font-semibold text-gray-900">Mis conversaciones</h1>
            <button type="button" id="btn-nuevo-chat" class="btn btn-primario btn-chico w-full mt-3">+ Nuevo chat</button>
        </div>
        <div id="contacts-list" aria-live="polite">
            <div class="loading">Cargando conversaciones…</div>
        </div>
    </aside>

    <section class="chat-main" id="chat-main" aria-label="Conversación">
        <div class="chat-empty" id="chat-vacio">
            <p class="text-gray-400">Selecciona una conversación para comenzar</p>
        </div>

        <div class="hidden flex-col h-full" id="chat-activo">
            <div class="chat-header">
                <div class="flex items-center gap-3">
                    <button type="button" id="btn-volver" class="md:hidden text-gray-600" aria-label="Volver a las conversaciones">←</button>
                    <div class="contact-avatar" id="chat-avatar" aria-hidden="true"></div>
                    <div>
                        <h2 class="text-lg font-semibold text-gray-900" id="chat-nombre"></h2>
                        <p class="text-xs text-gray-500" id="chat-escribiendo" aria-live="polite"></p>
                    </div>
                </div>
                <a href="propuestas.php" class="text-sm enlace">Propuestas</a>
            </div>
            <div class="aviso-revision hidden" id="chat-revision" role="status" data-revision></div>
            <div class="chat-messages" id="messages-container" aria-live="polite"></div>
            <div class="chat-foto-previa hidden" id="foto-previa">
                <img id="foto-previa-img" alt="Vista previa de la foto que vas a enviar">
                <div class="flex gap-2">
                    <button type="button" id="foto-enviar" class="btn btn-primario btn-chico">Enviar foto</button>
                    <button type="button" id="foto-cancelar" class="btn btn-secundario btn-chico">Cancelar</button>
                </div>
            </div>
            <form class="chat-input-area" id="form-mensaje" autocomplete="off">
                <button type="button" id="btn-foto" class="chat-adjuntar" aria-label="Adjuntar foto" title="Adjuntar foto (JPG o PNG, máx. 5 MB)">📷</button>
                <div class="flex-1">
                    <label for="message-input" class="sr-only">Mensaje</label>
                    <textarea id="message-input" class="chat-input" placeholder="Escribe tu mensaje…" title="Enter envía · Shift+Enter agrega una línea" rows="1" maxlength="500"></textarea>
                    <p class="text-xs text-gray-400 text-right" id="contador">0/500</p>
                </div>
                <button type="submit" class="chat-send-btn">Enviar</button>
            </form>
        </div>
    </section>
</div>

<div id="modal-usuarios" class="modal hidden" role="dialog" aria-modal="true" aria-labelledby="modal-titulo">
    <div class="modal-caja">
        <div class="modal-cabecera">
            <h2 id="modal-titulo" class="text-lg font-semibold text-gray-900">Iniciar nueva conversación</h2>
            <button type="button" id="modal-cerrar" class="text-2xl text-gray-500" aria-label="Cerrar">×</button>
        </div>
        <div class="p-5">
            <label for="search-usuarios" class="sr-only">Buscar usuario por nombre</label>
            <input type="search" id="search-usuarios" class="campo mb-4" placeholder="Buscar usuario por nombre…" maxlength="60">
            <div id="usuarios-lista" class="flex flex-col gap-2"></div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
