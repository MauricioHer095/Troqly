<?php
/** Pie común. Variable opcional: $js_extra (array de rutas o URLs). */
?>
</main>
<?php if (empty($sin_pie)): ?>
<footer class="bg-gray-900 text-gray-300 mt-12">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 flex flex-col md:flex-row justify-between items-center gap-4">
        <div class="flex items-center gap-3">
            <img src="<?= e(url('assets/img/logo-icono.png')) ?>" alt="" width="36" height="36" class="logo-pie">
            <div>
                <p class="font-semibold text-white">Troqly</p>
                <p class="text-xs text-gray-400">Intercambia, negocia y conecta · Proyecto escolar del TecNM Campus Querétaro © 2026</p>
            </div>
        </div>
        <div class="flex items-center gap-6 text-sm">
            <a href="<?= e(url('terminos.php')) ?>" class="hover:text-emerald-400">Términos y condiciones</a>
            <a href="<?= e(url('privacidad.php')) ?>" class="hover:text-emerald-400">Aviso de privacidad</a>
        </div>
    </div>
</footer>
<?php endif; ?>
<script src="<?= e(url('assets/js/app.js')) ?>"></script>
<?php foreach (($js_extra ?? []) as $script): ?>
<script src="<?= e(strpos($script, 'https://') === 0 ? $script : url($script)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
