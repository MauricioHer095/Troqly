/* Troqly - formulario de publicación: widget de Cloudinary y validación de la foto (RF03). */
(function () {
  'use strict';
  var boton = document.getElementById('upload_widget');
  var form = document.getElementById('formPublicar');
  if (!boton || !form) return;
  var campo = document.getElementById('imagen_url');
  var errorFoto = document.getElementById('error_foto');

  var widget = null;
  boton.addEventListener('click', function () {
    if (!window.cloudinary) {
      alert('No se pudo cargar el servicio de fotos. Revisa tu conexión a internet.');
      return;
    }
    if (!widget) {
      widget = window.cloudinary.createUploadWidget({
        cloudName: boton.dataset.cloud,
        uploadPreset: boton.dataset.preset,
        sources: ['local', 'camera'],
        multiple: false,
        maxFiles: 1,
        clientAllowedFormats: ['jpg', 'jpeg', 'png'],
        maxFileSize: 5242880,
        language: 'es'
      }, function (error, result) {
        if (!error && result && result.event === 'success') {
          campo.value = result.info.secure_url;
          document.getElementById('img_preview').src = result.info.secure_url;
          document.getElementById('preview').classList.remove('hidden');
          errorFoto.classList.add('hidden');
          boton.textContent = 'Cambiar foto *';
        }
      });
    }
    widget.open();
  });

  form.addEventListener('submit', function (ev) {
    if (!campo.value) {
      ev.preventDefault();
      errorFoto.classList.remove('hidden');
      boton.focus();
    }
  });
})();
