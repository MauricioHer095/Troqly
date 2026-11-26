/*
 * Troqly - chat 1 a 1 (RF09, RF14, RF15, RF17).
 * Todo el contenido de usuarios se inserta con textContent: nunca con innerHTML.
 */
(function () {
  'use strict';

  var raiz = document.getElementById('chat');
  if (!raiz) return;

  var API = 'api/chat_handler.php';
  var MAX = 500;
  var POLL_MENSAJES = 2000;
  var POLL_CONTACTOS = 5000;

  var $ = function (id) { return document.getElementById(id); };
  var lista = $('contacts-list');
  var contenedor = $('messages-container');
  var entrada = $('message-input');
  var contador = $('contador');

  var estado = {
    contacto: null,
    ultimoId: 0,
    primerId: 0,
    hayMas: false,
    cargandoAnteriores: false,
    ids: {},
    timerMensajes: null,
    ultimoEscribiendo: 0,
    fotoPendiente: null,
    pidiendo: false
  };

  // ------------------------------------------------------------ utilidades
  var decodificar = window.Troqly.decodificar;

  function crear(etiqueta, clase, texto) {
    var el = document.createElement(etiqueta);
    if (clase) el.className = clase;
    if (texto !== undefined && texto !== null) el.textContent = texto;
    return el;
  }

  function pedir(url, opciones) {
    return window.Troqly.api(url, opciones).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (datos) {
        if (!r.ok) {
          var err = new Error(datos.error || 'Error ' + r.status);
          err.status = r.status;
          throw err;
        }
        return datos;
      });
    });
  }

  function post(datos) {
    var cuerpo = new URLSearchParams();
    Object.keys(datos).forEach(function (k) { cuerpo.append(k, datos[k]); });
    return pedir(API, { method: 'POST', body: cuerpo });
  }

  function cercaDelFinal() {
    return contenedor.scrollHeight - contenedor.scrollTop - contenedor.clientHeight < 80;
  }

  function alFinal() { contenedor.scrollTop = contenedor.scrollHeight; }

  // ------------------------------------------------------------ contactos
  function cargarContactos() {
    return pedir(API + '?action=obtener_contactos').then(function (d) {
      pintarContactos(d.contactos || []);
    }).catch(function () { /* se reintenta en el siguiente ciclo */ });
  }

  function pintarContactos(contactos) {
    var frag = document.createDocumentFragment();
    if (!contactos.length) {
      frag.appendChild(crear('div', 'loading', 'Sin conversaciones aún'));
    }
    contactos.forEach(function (c) {
      var item = crear('button', 'contact-item' + (estado.contacto && estado.contacto.id === c.id ? ' active' : ''));
      item.type = 'button';
      item.dataset.userId = c.id;
      item.appendChild(crear('div', 'contact-avatar', (c.nombre || '?').charAt(0).toUpperCase()));
      var info = crear('div', 'contact-info');
      info.appendChild(crear('div', 'contact-name', c.nombre));
      info.appendChild(crear('div', 'contact-last-message', decodificar(c.ultimo_mensaje || '')));
      item.appendChild(info);
      var lado = crear('div', 'contact-lado');
      lado.appendChild(crear('span', 'text-xs text-gray-400', c.ultima_hora || ''));
      if (c.mensajes_sin_leer > 0 && !(estado.contacto && estado.contacto.id === c.id)) {
        lado.appendChild(crear('span', 'badge-unread', String(c.mensajes_sin_leer)));
      }
      item.appendChild(lado);
      item.addEventListener('click', function () { abrir({ id: c.id, nombre: c.nombre }); });
      frag.appendChild(item);
    });
    lista.replaceChildren(frag);
  }

  // ------------------------------------------------------------ mensajes
  function burbuja(m) {
    // Lo que viene del servidor está escapado; la burbuja local (recién escrita) no.
    var texto = m.local ? (m.contenido || '') : decodificar(m.contenido);
    var fila = crear('div', 'message ' + (m.mio ? 'message-sent' : 'message-received') + (m.tipo === 'sistema' || m.tipo === 'propuesta' ? ' message-sistema' : ''));
    if (m.id) fila.dataset.id = m.id;
    var caja = crear('div');
    var contenido = crear('div', 'message-content');
    if (m.tipo === 'imagen' && m.imagen_url) {
      var enlace = crear('a');
      enlace.href = m.imagen_url;
      enlace.target = '_blank';
      enlace.rel = 'noopener noreferrer';
      var img = crear('img', 'message-imagen');
      img.src = m.imagen_url;
      img.alt = 'Foto enviada en el chat';
      img.loading = 'lazy';
      enlace.appendChild(img);
      contenido.appendChild(enlace);
      if (texto) contenido.appendChild(crear('p', '', texto));
    } else {
      contenido.textContent = texto;
    }
    if (m.tipo === 'propuesta') {
      var ver = crear('a', 'message-accion', 'Ver propuestas');
      ver.href = 'propuestas.php';
      contenido.appendChild(ver);
    }
    caja.appendChild(contenido);
    var tiempo = crear('div', 'message-time', m.hoy ? m.hora : (m.fecha + ' ' + m.hora));
    caja.appendChild(tiempo);
    fila.appendChild(caja);
    return fila;
  }

  function agregarMensajes(mensajes, alInicio) {
    var frag = document.createDocumentFragment();
    mensajes.forEach(function (m) {
      if (estado.ids[m.id]) return;
      estado.ids[m.id] = true;
      frag.appendChild(burbuja(m));
      if (m.id > estado.ultimoId) estado.ultimoId = m.id;
      if (!estado.primerId || m.id < estado.primerId) estado.primerId = m.id;
    });
    if (alInicio) {
      var marcador = contenedor.querySelector('.cargar-anteriores');
      contenedor.insertBefore(frag, marcador ? marcador.nextSibling : contenedor.firstChild);
    } else {
      contenedor.appendChild(frag);
    }
  }

  function marcadorAnteriores() {
    var actual = contenedor.querySelector('.cargar-anteriores');
    if (estado.hayMas && !actual) {
      var b = crear('button', 'cargar-anteriores', 'Cargar mensajes anteriores');
      b.type = 'button';
      b.addEventListener('click', cargarAnteriores);
      contenedor.insertBefore(b, contenedor.firstChild);
    } else if (!estado.hayMas && actual) {
      actual.remove();
    }
  }

  function abrir(contacto) {
    estado.contacto = contacto;
    estado.ultimoId = 0;
    estado.primerId = 0;
    estado.ids = {};
    estado.hayMas = false;
    clearInterval(estado.timerMensajes);
    contenedor.replaceChildren(crear('div', 'loading', 'Cargando mensajes…'));
    $('chat-nombre').textContent = contacto.nombre;
    $('chat-avatar').textContent = (contacto.nombre || '?').charAt(0).toUpperCase();
    $('chat-escribiendo').textContent = '';
    mostrarRevision([]);
    $('chat-vacio').classList.add('hidden');
    $('chat-activo').classList.remove('hidden');
    $('chat-activo').classList.add('flex');
    raiz.classList.add('conversacion-abierta');
    cancelarFoto();
    document.querySelectorAll('.contact-item').forEach(function (el) {
      el.classList.toggle('active', Number(el.dataset.userId) === contacto.id);
    });

    pedir(API + '?action=obtener_mensajes&usuario_id_destinatario=' + contacto.id).then(function (d) {
      if (!estado.contacto || estado.contacto.id !== contacto.id) return;
      contenedor.replaceChildren();
      if (d.contacto && d.contacto.nombre) $('chat-nombre').textContent = d.contacto.nombre;
      estado.hayMas = !!d.hay_mas;
      marcadorAnteriores();
      agregarMensajes(d.mensajes || [], false);
      if (!(d.mensajes || []).length) contenedor.appendChild(crear('div', 'loading sin-mensajes', 'Aún no hay mensajes. ¡Escribe el primero!'));
      alFinal();
      mostrarEscribiendo(d.escribiendo);
      mostrarRevision(d.en_revision);
      cargarContactos();
      entrada.focus();
    }).catch(function (err) {
      contenedor.replaceChildren(crear('div', 'loading', err.message || 'No se pudo abrir la conversación.'));
    });
    estado.timerMensajes = setInterval(consultarNuevos, POLL_MENSAJES);
  }

  function consultarNuevos() {
    if (!estado.contacto || estado.pidiendo) return;
    estado.pidiendo = true;
    var id = estado.contacto.id;
    pedir(API + '?action=obtener_mensajes&usuario_id_destinatario=' + id + '&desde_id=' + (estado.ultimoId || 0)).then(function (d) {
      if (!estado.contacto || estado.contacto.id !== id) return;
      var abajo = cercaDelFinal();
      if ((d.mensajes || []).length) {
        var vacio = contenedor.querySelector('.sin-mensajes');
        if (vacio) vacio.remove();
        agregarMensajes(d.mensajes, false);
        if (abajo) alFinal();
      }
      mostrarEscribiendo(d.escribiendo);
      mostrarRevision(d.en_revision);
    }).catch(function () { /* reintento automático */ }).then(function () { estado.pidiendo = false; });
  }

  function cargarAnteriores() {
    if (!estado.contacto || !estado.hayMas || estado.cargandoAnteriores) return;
    estado.cargandoAnteriores = true;
    var alturaAntes = contenedor.scrollHeight;
    var posicion = contenedor.scrollTop;
    var id = estado.contacto.id;
    pedir(API + '?action=obtener_mensajes&usuario_id_destinatario=' + id + '&antes_id=' + estado.primerId).then(function (d) {
      if (!estado.contacto || estado.contacto.id !== id) return;
      estado.hayMas = !!d.hay_mas;
      agregarMensajes(d.mensajes || [], true);
      marcadorAnteriores();
      contenedor.scrollTop = contenedor.scrollHeight - alturaAntes + posicion;
    }).catch(function () {}).then(function () { estado.cargandoAnteriores = false; });
  }

  // Leyenda arriba del chat cuando un artículo de sus propuestas está en revisión por un administrador.
  function mostrarRevision(lista) {
    var aviso = $('chat-revision');
    if (!aviso) return;
    lista = lista || [];
    aviso.replaceChildren();
    lista.forEach(function (a) {
      aviso.appendChild(crear('p', '', 'Artículo «' + a.titulo + '» en revisión: un administrador debe aprobarlo antes de continuar con el trueque.'));
    });
    aviso.classList.toggle('hidden', !lista.length);
  }

  function mostrarEscribiendo(activo) {
    $('chat-escribiendo').textContent = activo ? 'escribiendo…' : '';
  }

  // ------------------------------------------------------------ envío con reintento
  function enviar(datos, burbujaLocal) {
    burbujaLocal.classList.remove('message-error');
    burbujaLocal.classList.add('message-enviando');
    var aviso = burbujaLocal.querySelector('.message-estado');
    if (aviso) aviso.remove();
    var payload = Object.assign({ action: 'enviar_mensaje', usuario_id_destinatario: estado.contacto.id }, datos);
    return post(payload).then(function (d) {
      burbujaLocal.classList.remove('message-enviando');
      if (d.mensaje) {
        if (estado.ids[d.mensaje.id]) {
          burbujaLocal.remove();
        } else {
          estado.ids[d.mensaje.id] = true;
          burbujaLocal.dataset.id = d.mensaje.id;
          if (d.mensaje.id > estado.ultimoId) estado.ultimoId = d.mensaje.id;
        }
      }
      cargarContactos();
    }).catch(function (err) {
      burbujaLocal.classList.remove('message-enviando');
      burbujaLocal.classList.add('message-error');
      var caja = crear('div', 'message-estado');
      caja.appendChild(crear('span', '', '⚠ Mensaje pendiente de envío' + (err.status && err.status !== 500 ? ': ' + err.message : '')));
      if (!err.status || err.status >= 500 || err.status === 429) {
        var reintentar = crear('button', 'message-reintentar', 'Reintentar');
        reintentar.type = 'button';
        reintentar.addEventListener('click', function () { enviar(datos, burbujaLocal); });
        caja.appendChild(reintentar);
      }
      burbujaLocal.firstChild.appendChild(caja);
    });
  }

  function enviarTexto() {
    var texto = entrada.value.trim();
    if (!texto || !estado.contacto) return;
    if (texto.length > MAX) {
      alert('El mensaje no puede pasar de ' + MAX + ' caracteres.');
      return;
    }
    if (window.Troqly.textoPeligroso(texto)) {
      alert('Tu mensaje contiene código HTML o JavaScript no permitido (por ejemplo <script>). Quítalo e intenta de nuevo.');
      return;
    }
    var vacio = contenedor.querySelector('.sin-mensajes');
    if (vacio) vacio.remove();
    var local = burbuja({ mio: true, local: true, tipo: 'texto', contenido: texto, hoy: true, hora: horaLocal() });
    contenedor.appendChild(local);
    alFinal();
    entrada.value = '';
    actualizarContador();
    ajustarAltura();
    avisarEscribiendo(false);
    enviar({ tipo: 'texto', contenido: texto }, local);
  }

  function horaLocal() {
    var d = new Date();
    return ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2);
  }

  // ------------------------------------------------------------ fotos (RF15)
  var widget = null;
  function abrirWidget() {
    if (!estado.contacto) return;
    if (!window.cloudinary) {
      alert('No se pudo cargar el servicio de fotos. Revisa tu conexión a internet.');
      return;
    }
    if (!widget) {
      widget = window.cloudinary.createUploadWidget({
        cloudName: raiz.dataset.cloud,
        uploadPreset: raiz.dataset.preset,
        sources: ['local', 'camera'],
        multiple: false,
        maxFiles: 1,
        clientAllowedFormats: ['jpg', 'jpeg', 'png'],
        maxFileSize: 5242880,
        language: 'es'
      }, function (error, result) {
        if (!error && result && result.event === 'success') {
          var info = result.info || {};
          var formato = String(info.format || '').toLowerCase();
          if (['jpg', 'jpeg', 'png'].indexOf(formato) === -1 || info.bytes > 5242880) {
            alert('Solo se aceptan fotos JPG o PNG de máximo 5 MB.');
            return;
          }
          mostrarPrevia(info.secure_url);
        }
      });
    }
    widget.open();
  }

  function mostrarPrevia(url) {
    estado.fotoPendiente = url;
    $('foto-previa-img').src = url;
    $('foto-previa').classList.remove('hidden');
  }

  function cancelarFoto() {
    estado.fotoPendiente = null;
    $('foto-previa').classList.add('hidden');
    $('foto-previa-img').removeAttribute('src');
  }

  function enviarFoto() {
    if (!estado.fotoPendiente || !estado.contacto) return;
    var url = estado.fotoPendiente;
    var local = burbuja({ mio: true, local: true, tipo: 'imagen', imagen_url: url, contenido: '', hoy: true, hora: horaLocal() });
    contenedor.appendChild(local);
    alFinal();
    cancelarFoto();
    enviar({ tipo: 'imagen', imagen_url: url }, local);
  }

  // ------------------------------------------------------------ indicador de escritura (RF17)
  function avisarEscribiendo(activo) {
    if (!estado.contacto) return;
    var ahora = Date.now();
    if (activo && ahora - estado.ultimoEscribiendo < 1500) return;
    estado.ultimoEscribiendo = activo ? ahora : 0;
    post({ action: 'escribiendo', usuario_id_destinatario: estado.contacto.id, estado: activo ? '1' : '0' }).catch(function () {});
  }

  // ------------------------------------------------------------ entrada de texto
  function actualizarContador() {
    contador.textContent = entrada.value.length + '/' + MAX;
    contador.classList.toggle('text-red-600', entrada.value.length >= MAX);
  }
  function ajustarAltura() {
    entrada.style.height = 'auto';
    entrada.style.height = Math.min(entrada.scrollHeight, 120) + 'px';
  }
  entrada.addEventListener('input', function () {
    actualizarContador();
    ajustarAltura();
    if (entrada.value.trim()) avisarEscribiendo(true);
  });
  entrada.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
      e.preventDefault();
      enviarTexto();
    }
  });
  $('form-mensaje').addEventListener('submit', function (e) { e.preventDefault(); enviarTexto(); });
  $('btn-foto').addEventListener('click', abrirWidget);
  $('foto-enviar').addEventListener('click', enviarFoto);
  $('foto-cancelar').addEventListener('click', cancelarFoto);
  contenedor.addEventListener('scroll', function () { if (contenedor.scrollTop < 40) cargarAnteriores(); });
  $('btn-volver').addEventListener('click', function () {
    raiz.classList.remove('conversacion-abierta');
  });

  // ------------------------------------------------------------ buscador de usuarios
  var modal = $('modal-usuarios');
  var buscador = $('search-usuarios');
  var resultados = $('usuarios-lista');
  var temporizadorBusqueda = null;

  function abrirModal() {
    modal.classList.remove('hidden');
    buscador.value = '';
    resultados.replaceChildren(crear('div', 'loading', 'Escribe al menos 2 letras del nombre.'));
    buscador.focus();
  }
  function cerrarModal() { modal.classList.add('hidden'); }

  $('btn-nuevo-chat').addEventListener('click', abrirModal);
  $('modal-cerrar').addEventListener('click', cerrarModal);
  modal.addEventListener('click', function (e) { if (e.target === modal) cerrarModal(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !modal.classList.contains('hidden')) cerrarModal(); });
  buscador.addEventListener('input', function () {
    clearTimeout(temporizadorBusqueda);
    temporizadorBusqueda = setTimeout(buscar, 300);
  });

  function buscar() {
    var q = buscador.value.trim();
    if (q.length < 2) {
      resultados.replaceChildren(crear('div', 'loading', 'Escribe al menos 2 letras del nombre.'));
      return;
    }
    pedir(API + '?action=buscar_usuarios&q=' + encodeURIComponent(q)).then(function (d) {
      var frag = document.createDocumentFragment();
      if (!(d.usuarios || []).length) frag.appendChild(crear('div', 'loading', 'No se encontraron usuarios.'));
      (d.usuarios || []).forEach(function (u) {
        var item = crear('button', 'contact-item');
        item.type = 'button';
        item.appendChild(crear('div', 'contact-avatar', u.nombre.charAt(0).toUpperCase()));
        var info = crear('div', 'contact-info');
        info.appendChild(crear('div', 'contact-name', u.nombre));
        item.appendChild(info);
        item.addEventListener('click', function () { cerrarModal(); abrir({ id: u.id, nombre: u.nombre }); });
        frag.appendChild(item);
      });
      resultados.replaceChildren(frag);
    }).catch(function () {
      resultados.replaceChildren(crear('div', 'loading', 'No se pudo buscar. Intenta de nuevo.'));
    });
  }

  // ------------------------------------------------------------ inicio
  cargarContactos();
  setInterval(cargarContactos, POLL_CONTACTOS);
  var abrirId = Number(raiz.dataset.abrir || 0);
  if (abrirId > 0) {
    pedir(API + '?action=usuario&id=' + abrirId).then(function (d) {
      if (d.usuario) abrir(d.usuario);
    }).catch(function () {});
  }
})();
