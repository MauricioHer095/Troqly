/*
 * Troqly - comportamiento común a todas las páginas:
 * menú móvil, validación en tiempo real, confirmaciones, contadores de la barra
 * y avisos del navegador de mensajes nuevos (RF16).
 */
(function () {
  'use strict';

  var body = document.body;
  var raiz = body.dataset.raiz || '';
  var meta = document.querySelector('meta[name="csrf-token"]');
  var csrf = meta ? meta.content : '';

  // Ayudante para peticiones a la API con el token CSRF.
  window.Troqly = {
    raiz: raiz,
    csrf: csrf,
    api: function (url, opciones) {
      opciones = opciones || {};
      opciones.headers = Object.assign({ 'X-CSRF-Token': csrf, 'Accept': 'application/json' }, opciones.headers || {});
      opciones.credentials = 'same-origin';
      return fetch(raiz + url, opciones);
    },
    // Los mensajes del chat llegan escapados desde la base (&lt; &gt; &amp; &quot; &#039;).
    // Se decodifican solo para mostrarlos con textContent, que nunca interpreta HTML.
    decodificar: function (texto) {
      return String(texto == null ? '' : texto)
        .replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&quot;/g, '"')
        .replace(/&#0?39;/g, "'").replace(/&amp;/g, '&');
    },
    // Misma regla que el filtro del servidor: etiquetas peligrosas o atributos on…= se rechazan.
    textoPeligroso: function (texto) {
      return /<\s*\/?\s*(script|iframe|frame|frameset|object|embed|applet|style|link|meta|base|form|svg|math|template|noscript|xml|import)\b/i.test(texto)
        || /<[^>]*\bon[a-z]+\s*=/i.test(texto) || /(java|vb)script\s*:/i.test(texto);
    }
  };

  // ------------------------------------------------------------ Menú móvil
  var boton = document.getElementById('menuToggle');
  var menu = document.getElementById('menuMovil');
  if (boton && menu) {
    boton.addEventListener('click', function () {
      var abierto = menu.classList.toggle('hidden') === false;
      boton.setAttribute('aria-expanded', abierto ? 'true' : 'false');
      boton.setAttribute('aria-label', abierto ? 'Cerrar menú' : 'Abrir menú');
    });
  }

  // ------------------------------------------------------------ Confirmaciones
  document.querySelectorAll('form[data-confirmar]').forEach(function (f) {
    f.addEventListener('submit', function (e) {
      if (!window.confirm(f.getAttribute('data-confirmar'))) e.preventDefault();
    });
  });

  // ------------------------------------------------------------ Validación en tiempo real
  function ayuda(nombre) { return document.querySelector('[data-ayuda="' + nombre + '"]'); }
  function marcar(input, ok) {
    input.classList.toggle('campo-error', ok === false);
    input.classList.toggle('campo-ok', ok === true);
    input.setAttribute('aria-invalid', ok === false ? 'true' : 'false');
  }

  var email = document.querySelector('[data-validar="email"]');
  if (email) {
    email.addEventListener('input', function () {
      var v = email.value.trim();
      var ok = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v);
      marcar(email, v === '' ? null : ok);
      var a = ayuda('email');
      if (a) a.textContent = v === '' || ok ? '' : 'Revisa el formato del correo (ejemplo: nombre@correo.com).';
    });
  }

  var tel = document.querySelector('[data-validar="telefono"]');
  if (tel) {
    tel.addEventListener('input', function () {
      tel.value = tel.value.replace(/\D/g, '').slice(0, 10);
      marcar(tel, tel.value === '' ? null : tel.value.length === 10);
    });
  }

  var pass = document.querySelector('[data-validar="password"]');
  var conf = document.querySelector('[data-validar="confirmar"]');
  function revisarPassword() {
    if (!pass) return;
    var v = pass.value;
    var reglas = { largo: v.length >= 8, mayuscula: /[A-ZÁÉÍÓÚÑ]/.test(v), numero: /\d/.test(v) };
    var lista = document.querySelector('[data-reglas="password"]');
    if (lista) {
      Object.keys(reglas).forEach(function (r) {
        var li = lista.querySelector('[data-regla="' + r + '"]');
        if (li) li.classList.toggle('cumple', reglas[r]);
      });
    }
    marcar(pass, v === '' ? null : (reglas.largo && reglas.mayuscula && reglas.numero));
    if (conf) {
      var a = ayuda('confirmar');
      var iguales = conf.value === v;
      marcar(conf, conf.value === '' ? null : iguales);
      if (a) a.textContent = conf.value === '' || iguales ? '' : 'Las contraseñas no coinciden.';
    }
  }
  if (pass) pass.addEventListener('input', revisarPassword);
  if (conf) conf.addEventListener('input', revisarPassword);

  // ------------------------------------------------------------ Contadores y avisos (RF16)
  if (body.dataset.sesion !== '1') return;

  var avisosActivos = body.dataset.avisos === '1';
  var botonPermiso = document.querySelector('[data-activar-avisos]');
  var estadoPermiso = document.querySelector('[data-estado-permiso]');
  function mostrarPermiso() {
    if (!estadoPermiso) return;
    if (!('Notification' in window)) { estadoPermiso.textContent = 'Este navegador no permite avisos.'; return; }
    var textos = { granted: 'Permitidos en este navegador.', denied: 'Bloqueados en este navegador (cámbialo en la configuración del sitio).', 'default': 'Aún no los permites en este navegador.' };
    estadoPermiso.textContent = textos[Notification.permission] || '';
    if (botonPermiso) botonPermiso.classList.toggle('hidden', Notification.permission !== 'default');
  }
  if (botonPermiso) {
    botonPermiso.addEventListener('click', function () {
      if ('Notification' in window) Notification.requestPermission().then(mostrarPermiso);
    });
  }
  mostrarPermiso();

  // Se guarda el último mensaje ya avisado para no repetir avisos al cambiar de página.
  var CLAVE = 'troqly_ultimo_aviso_' + (body.dataset.usuario || '0');
  function leerUltimo() { try { var v = sessionStorage.getItem(CLAVE); return v === null ? null : Number(v); } catch (e) { return null; } }
  function guardarUltimo(v) { try { sessionStorage.setItem(CLAVE, String(v)); } catch (e) { /* sin almacenamiento */ } }
  var ultimo = leerUltimo(); // null = aún no hay línea base

  function pintarBadge(nombre, n) {
    document.querySelectorAll('[data-badge="' + nombre + '"]').forEach(function (b) {
      b.textContent = String(n);
      b.classList.toggle('hidden', !n);
    });
  }

  function avisar(m) {
    if (!avisosActivos || !('Notification' in window) || Notification.permission !== 'granted' || !document.hidden) return;
    try {
      var n = new Notification(m.remitente, { body: window.Troqly.decodificar(m.texto), tag: 'troqly-mensaje-' + m.id, icon: raiz + 'assets/img/icono-192.png' });
      n.onclick = function () {
        window.focus();
        window.location.href = raiz + 'chat.php?usuario_id_destinatario=' + m.remitente_id;
        n.close();
      };
    } catch (e) { /* algunos navegadores móviles no permiten avisos fuera de un service worker */ }
  }

  function consultar() {
    var url = 'api/chat_handler.php?action=estado' + (ultimo === null ? '' : '&base=1&desde=' + ultimo);
    window.Troqly.api(url).then(function (r) {
      return r.ok ? r.json() : null;
    }).then(function (d) {
      if (!d || !d.success) return;
      pintarBadge('mensajes', d.sin_leer);
      pintarBadge('propuestas', d.propuestas);
      if (d.aprobaciones !== undefined) pintarBadge('aprobaciones', d.aprobaciones);
      avisosActivos = !!d.avisos;
      if (ultimo !== null) (d.nuevos || []).forEach(avisar);
      if (ultimo === null || d.ultimo_id > ultimo) {
        ultimo = d.ultimo_id || 0;
        guardarUltimo(ultimo);
      }
    }).catch(function () { /* sin conexión: se reintenta */ });
  }
  if (ultimo === null) consultar();
  setInterval(consultar, 5000);
})();
