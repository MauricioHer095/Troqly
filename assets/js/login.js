/**
 * Troqly - RF19: botón "Entrar" bloqueado con cuenta regresiva.
 * El servidor calcula los segundos que faltan con la hora de la base (bloqueado_hasta)
 * y los pone en data-bloqueo-segundos en cada carga, así que recargar no salta el bloqueo.
 */
(function () {
  'use strict';
  var form = document.getElementById('formLogin');
  if (!form) return;
  var segundos = parseInt(form.dataset.bloqueoSegundos, 10) || 0;
  if (segundos <= 0) return;

  var boton = document.getElementById('btnEntrar');
  var aviso = document.getElementById('aviso-bloqueo');
  var reloj = document.getElementById('cuenta-regresiva');
  var correo = document.getElementById('email');
  var correoBloqueado = (form.dataset.bloqueoEmail || '').toLowerCase();
  var fin = Date.now() + segundos * 1000;
  var timer = null;

  function formato(s) {
    var m = Math.floor(s / 60);
    var r = s % 60;
    return (m < 10 ? '0' : '') + m + ':' + (r < 10 ? '0' : '') + r;
  }

  function mismoCorreo() {
    return !correo || correo.value.trim().toLowerCase() === correoBloqueado;
  }

  function pintar() {
    var resta = Math.max(0, Math.ceil((fin - Date.now()) / 1000));
    if (resta === 0) {
      clearInterval(timer);
      boton.disabled = false;
      aviso.classList.add('hidden');
      return;
    }
    reloj.textContent = formato(resta);
    // Solo se bloquea la cuenta afectada: si escribe otro correo, el botón se habilita.
    var bloquear = mismoCorreo();
    boton.disabled = bloquear;
    aviso.classList.toggle('hidden', !bloquear);
  }

  form.addEventListener('submit', function (ev) {
    if (boton.disabled) ev.preventDefault();
  });
  if (correo) correo.addEventListener('input', pintar);
  pintar();
  timer = setInterval(pintar, 1000);
})();
