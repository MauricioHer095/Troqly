/* Troqly v2 · pruebas de extremo a extremo por requisito (Playwright + Chromium). */
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');

const B = 'http://127.0.0.1:8100/';
const S = path.resolve(__dirname, '..');
const V2 = S + '/v2';
const DB = __dirname + '/test.db';
const OUT = __dirname + '/evidencias';
fs.mkdirSync(OUT, { recursive: true });
const R = [];
const sleep = ms => new Promise(r => setTimeout(r, ms));

function log(req, prueba, ok, evidencia) {
  const r = ok === true ? 'PASA' : ok === false ? 'FALLA' : ok;
  R.push({ requisito: req, prueba, resultado: r, evidencia });
  console.log(`${r.padEnd(6)} ${req.padEnd(6)} ${prueba} — ${evidencia}`);
}
function sql(q, ...p) { return JSON.parse(execFileSync('php', [__dirname + '/sql.php', DB, q, ...p.map(String)]).toString()); }
function totp(secreto, desplazamiento = 0) { return execFileSync('php', [__dirname + '/totp.php', V2, secreto, String(desplazamiento)]).toString(); }
const logAtaques = () => fs.existsSync(V2 + '/logs/security.log') ? fs.readFileSync(V2 + '/logs/security.log', 'utf8') : '';
const logSeg = () => fs.existsSync(V2 + '/logs/seguridad.log') ? fs.readFileSync(V2 + '/logs/seguridad.log', 'utf8') : '';

async function nuevo(br, opts = {}) { const ctx = await br.newContext(opts); const p = await ctx.newPage(); return { ctx, p }; }
async function login(p, email, pass = 'Troqly2026') {
  await p.goto(B + 'login.php');
  await p.fill('#email', email); await p.fill('#password', pass);
  await Promise.all([p.waitForLoadState('load'), p.click('button[type=submit]')]);
}
async function token(p) { return p.evaluate(() => document.querySelector('meta[name=csrf-token]').content); }
async function postForm(p, url, datos, conToken = true) {
  const t = conToken ? await token(p) : '';
  return p.evaluate(async ({ url, datos, t }) => {
    const f = new URLSearchParams(); if (t) f.append('_csrf', t);
    for (const k in datos) f.append(k, datos[k]);
    const r = await fetch(url, { method: 'POST', body: f, redirect: 'follow' });
    return { status: r.status, url: r.url, html: await r.text() };
  }, { url: B + url, datos, t });
}
async function api(p, metodo, qs, datos, conToken = true) {
  const t = conToken ? await token(p) : '';
  return p.evaluate(async ({ metodo, qs, datos, t, B }) => {
    const o = { method: metodo, headers: t ? { 'X-CSRF-Token': t } : {} };
    if (datos) { const f = new URLSearchParams(); for (const k in datos) f.append(k, datos[k]); o.body = f; }
    const r = await fetch(B + 'api/chat_handler.php' + qs, o);
    const txt = await r.text(); let json = null; try { json = JSON.parse(txt); } catch (e) {}
    return { status: r.status, json, txt, ctype: r.headers.get('content-type') };
  }, { metodo, qs, datos, t, B });
}
const id = email => sql('SELECT id FROM usuarios WHERE email = ?', email)[0].id;

(async () => {
  const br = await chromium.launch();

  // ======================================================== RF01 Registro
  {
    const { ctx, p } = await nuevo(br);
    await p.goto(B + 'registro.php');
    log('RF01', 'Casilla de términos con enlaces', !!(await p.$('input[name=terminos]')) && !!(await p.$('a[href="terminos.php"]')) && !!(await p.$('a[href="privacidad.php"]')), 'checkbox + enlaces a terminos.php y privacidad.php');
    await p.fill('#password', 'abc');
    const cumpleDebil = await p.$$eval('[data-reglas] li.cumple', l => l.length);
    await p.fill('#password', 'Segura123');
    const cumpleFuerte = await p.$$eval('[data-reglas] li.cumple', l => l.length);
    log('RF01', 'Validación en tiempo real de la contraseña', cumpleDebil === 0 && cumpleFuerte === 3, `reglas cumplidas: "abc"=${cumpleDebil}/3, "Segura123"=${cumpleFuerte}/3`);
    await p.fill('#email', 'malo@'); const ayudaEmail = await p.textContent('[data-ayuda=email]');
    log('RF01', 'Validación en tiempo real del correo', /formato/.test(ayudaEmail), `aviso: "${ayudaEmail}"`);

    const casos = [
      ['contraseña débil', { nombre: 'Prueba', email: 'p1@troqly.test', telefono: '4421112233', password: 'abcdefgh', confirmar: 'abcdefgh', terminos: '1' }, /8 caracteres, una mayúscula y un número/],
      ['teléfono inválido', { nombre: 'Prueba', email: 'p2@troqly.test', telefono: 'abc', password: 'Segura123', confirmar: 'Segura123', terminos: '1' }, /10 dígitos/],
      ['correo inválido', { nombre: 'Prueba', email: 'no-es-correo', telefono: '4421112233', password: 'Segura123', confirmar: 'Segura123', terminos: '1' }, /correo válido/],
      ['sin aceptar términos', { nombre: 'Prueba', email: 'p3@troqly.test', telefono: '4421112233', password: 'Segura123', confirmar: 'Segura123' }, /aceptar los términos/],
      ['correo repetido', { nombre: 'Prueba', email: 'ana@troqly.test', telefono: '4421112233', password: 'Segura123', confirmar: 'Segura123', terminos: '1' }, /ya está registrado/],
      ['confirmación distinta', { nombre: 'Prueba', email: 'p4@troqly.test', telefono: '4421112233', password: 'Segura123', confirmar: 'Segura124', terminos: '1' }, /no coinciden/],
    ];
    for (const [nombre, datos, re] of casos) {
      const r = await postForm(p, 'registro.php', datos);
      log('RF01', 'Rechazo en servidor: ' + nombre, re.test(r.html) && !r.url.endsWith('login.php'), re.test(r.html) ? 'mensaje mostrado, cuenta no creada' : 'NO se mostró el error');
    }
    const n0 = sql("SELECT COUNT(*) n FROM usuarios WHERE email LIKE 'p_@troqly.test'")[0].n;
    log('RF01', 'Ninguna cuenta inválida creada', n0 === 0, `cuentas creadas con datos inválidos: ${n0}`);
    const sinToken = await postForm(p, 'registro.php', { nombre: 'X', email: 'x@troqly.test', telefono: '4421112233', password: 'Segura123', confirmar: 'Segura123', terminos: '1' }, false);
    log('RNF01', 'CSRF: registro sin token', sinToken.status === 400, `HTTP ${sinToken.status}`);
    const ok = await postForm(p, 'registro.php', { nombre: 'Nueva Persona', email: 'nueva@troqly.test', telefono: '4429998877', password: 'Segura123', confirmar: 'Segura123', terminos: '1' });
    const fila = sql("SELECT password, terminos_aceptados, rol, activo FROM usuarios WHERE email = 'nueva@troqly.test'")[0];
    log('RF01', 'Registro válido', ok.url.endsWith('login.php') && /Cuenta creada/.test(ok.html), 'redirige a login con "¡Cuenta creada!"');
    log('RF01', 'Contraseña con hash bcrypt y términos registrados', fila && fila.password.startsWith('$2y$') && !!fila.terminos_aceptados && fila.rol === 'usuario', `hash=${fila.password.slice(0, 7)}…, terminos_aceptados=${fila.terminos_aceptados}`);
    await ctx.close();
  }

  // ======================================================== RF02 Login / logout
  {
    const { ctx, p } = await nuevo(br);
    await p.goto(B + 'login.php');
    const antes = (await ctx.cookies()).find(c => c.name === 'troqly_sid');
    await login(p, 'ana@troqly.test');
    const despues = (await ctx.cookies()).find(c => c.name === 'troqly_sid');
    log('RF02', 'Login correcto', p.url().endsWith('index.php') && /Mi perfil/.test(await p.textContent('header')), 'redirige al inicio con sesión');
    log('RF02', 'Regenera el identificador de sesión', antes && despues && antes.value !== despues.value, `antes=${antes?.value.slice(0, 6)} después=${despues?.value.slice(0, 6)}`);
    log('RNF01', 'Cookie de sesión HttpOnly y SameSite=Lax', despues.httpOnly && despues.sameSite === 'Lax', `HttpOnly=${despues.httpOnly} SameSite=${despues.sameSite}`);
    await p.goto(B + 'logout.php');
    log('RF02', 'Logout por GET no cierra sesión', /Mi perfil/.test(await p.textContent('header')), 'GET logout.php solo redirige');
    await Promise.all([p.waitForLoadState('load'), p.click('header form[action$="logout.php"] button')]);
    await p.goto(B + 'perfil.php');
    log('RF02', 'Logout por POST cierra sesión', p.url().includes('login.php'), 'perfil.php pide login después de salir');
    await p.fill('#email', 'ana@troqly.test'); await p.fill('#password', 'Incorrecta1');
    await Promise.all([p.waitForLoadState('load'), p.click('button[type=submit]')]);
    const t1 = await p.textContent('.alerta-error');
    await p.fill('#email', 'nadie@troqly.test'); await p.fill('#password', 'Incorrecta1');
    await Promise.all([p.waitForLoadState('load'), p.click('button[type=submit]')]);
    const t2 = await p.textContent('.alerta-error');
    log('RF02', 'Error genérico (no revela si la cuenta existe)', t1.trim() === t2.trim(), `"${t1.trim()}"`);
    sql("UPDATE usuarios SET intentos_fallidos = 0 WHERE email = 'ana@troqly.test'");
    await login(p, 'ana@troqly.test');
    await p.goto(B + 'login.php?volver=https://sitio-malicioso.test');
    await ctx.close();
    const c2 = await nuevo(br);
    await c2.p.goto(B + 'login.php?volver=' + encodeURIComponent('https://sitio-malicioso.test/x'));
    await c2.p.fill('#email', 'ana@troqly.test'); await c2.p.fill('#password', 'Troqly2026');
    await Promise.all([c2.p.waitForLoadState('load'), c2.p.click('button[type=submit]')]);
    log('RNF01', 'Sin redirección abierta tras login', c2.p.url().startsWith(B), `destino: ${c2.p.url()}`);
    await c2.ctx.close();
  }

  // ======================================================== RF19 Bloqueo
  {
    const { ctx, p } = await nuevo(br);
    const email = 'beto@troqly.test';
    for (let i = 1; i <= 3; i++) { await p.goto(B + 'login.php'); await p.fill('#email', email); await p.fill('#password', 'Mala' + i + 'X'); await Promise.all([p.waitForLoadState('load'), p.click('button[type=submit]')]); }
    const i3 = sql('SELECT intentos_fallidos FROM usuarios WHERE email = ?', email)[0].intentos_fallidos;
    await login(p, email);
    const i0 = sql('SELECT intentos_fallidos FROM usuarios WHERE email = ?', email)[0].intentos_fallidos;
    log('RF19', 'Login correcto reinicia el contador', i3 === 3 && i0 === 0, `tras 3 fallos=${i3}, tras login correcto=${i0}`);
    await ctx.close();
    const c = await nuevo(br);
    let mensaje = '';
    const correoLog = V2 + '/logs/correo_salida.log';
    const correosAntes = fs.existsSync(correoLog) ? fs.readFileSync(correoLog, 'utf8').length : 0;
    for (let i = 1; i <= 5; i++) { await c.p.goto(B + 'login.php'); await c.p.fill('#email', email); await c.p.fill('#password', 'Mala' + i + 'X'); await Promise.all([c.p.waitForLoadState('load'), c.p.click('button[type=submit]')]); mensaje = await c.p.textContent(i < 5 ? '.alerta-error' : '#aviso-bloqueo'); }
    const bloq = sql('SELECT bloqueado_hasta FROM usuarios WHERE email = ?', email)[0].bloqueado_hasta;
    const minutos = Math.round((new Date(bloq.replace(' ', 'T')) - new Date()) / 60000);
    log('RF19', 'Bloqueo de 15 minutos al quinto intento fallido', /bloqueada 15 minutos por 5 intentos fallidos/.test(mensaje) && minutos >= 14 && minutos <= 15, `aviso: "${mensaje.replace(/\s+/g, ' ').trim()}"; bloqueado ~${minutos} min`);
    const correo = fs.existsSync(correoLog) ? fs.readFileSync(correoLog, 'utf8').slice(correosAntes) : '';
    log('RF19', 'Correo automático al bloquearse la cuenta', /Para: beto@troqly\.test/.test(correo) && /se bloqueó temporalmente/.test(correo) && /recuperar\.php/.test(correo), 'correo "Tu cuenta de Troqly se bloqueó temporalmente" con enlace a recuperar.php (modo demostración: logs/correo_salida.log)');
    const t1 = await c.p.textContent('#cuenta-regresiva');
    const deshab1 = await c.p.isDisabled('#btnEntrar');
    await sleep(2200);
    const t2 = await c.p.textContent('#cuenta-regresiva');
    const seg = t => { const [m, s] = t.split(':').map(Number); return m * 60 + s; };
    log('RF19', 'Botón "Entrar" deshabilitado con cuenta regresiva', deshab1 && /^\d\d:\d\d$/.test(t1) && seg(t1) <= 900 && seg(t1) > 880 && seg(t2) < seg(t1), `botón disabled; reloj ${t1} → ${t2}`);
    await c.p.goto(B + 'login.php');
    const t3 = await c.p.textContent('#cuenta-regresiva');
    const deshab2 = await c.p.isDisabled('#btnEntrar');
    const segServidor = Math.round((new Date(bloq.replace(' ', 'T')) - new Date()) / 1000);
    log('RF19', 'Recargar la página no salta el bloqueo (tiempo del servidor)', deshab2 && Math.abs(seg(t3) - segServidor) <= 2 && (await c.p.inputValue('#email')) === email, `tras recargar: botón disabled, reloj ${t3} (servidor: ${segServidor} s)`);
    await c.p.fill('#email', 'carla@troqly.test');
    const otroHab = !(await c.p.isDisabled('#btnEntrar'));
    await c.p.fill('#email', email);
    log('RF19', 'El bloqueo solo aplica a la cuenta bloqueada', otroHab && await c.p.isDisabled('#btnEntrar'), 'con otro correo el botón se habilita; con el bloqueado vuelve a deshabilitarse');
    const durante = await postForm(c.p, 'login.php', { email, password: 'Troqly2026' });
    log('RF19', 'Contraseña correcta rechazada durante el bloqueo (servidor)', /bloqueada/.test(durante.html) && durante.url.includes('login.php'), 'POST directo con la contraseña correcta: sigue en login con el aviso de bloqueo');
    sql("UPDATE usuarios SET bloqueado_hasta = '2000-01-01 00:00:00' WHERE email = ?", email);
    await c.p.goto(B + 'login.php');
    const hab = !(await c.p.isDisabled('#btnEntrar')) && !(await c.p.isVisible('#aviso-bloqueo'));
    await login(c.p, email);
    log('RF19', 'Acceso normal al vencer el bloqueo', hab && c.p.url().endsWith('index.php'), 'botón habilitado y login correcto después de los 15 minutos');
    log('RNF10', 'Bloqueo registrado en el log', /"evento":"cuenta_bloqueada"/.test(logSeg()), 'evento cuenta_bloqueada presente');
    await c.ctx.close();
  }

  // ======================================================== RF20 Recuperación
  {
    const { ctx, p } = await nuevo(br);
    const correoLog = V2 + '/logs/correo_salida.log';
    try { fs.unlinkSync(correoLog); } catch (e) {}
    await p.goto(B + 'recuperar.php'); await p.fill('#email', 'carla@troqly.test');
    await Promise.all([p.waitForLoadState('load'), p.click('button[type=submit]')]);
    const m1 = (await p.textContent('.alerta-exito')).trim();
    await p.goto(B + 'recuperar.php'); await p.fill('#email', 'noexiste@troqly.test');
    await Promise.all([p.waitForLoadState('load'), p.click('button[type=submit]')]);
    const m2 = (await p.textContent('.alerta-exito')).trim();
    log('RF20', 'Mismo mensaje exista o no el correo', m1 === m2, `"${m1}"`);
    const correo = fs.readFileSync(correoLog, 'utf8');
    const enlace = (correo.match(/http:\/\/127\.0\.0\.1:8100\/restablecer\.php\?token=([a-f0-9]{64})/) || [])[0];
    log('RF20', 'Correo con enlace de un solo uso', !!enlace && !/noexiste/.test(correo), 'enlace con token de 64 hex en el correo (modo demostración: logs/correo_salida.log)');
    const tok = enlace.split('=')[1];
    const enBD = sql('SELECT token_hash, expira, fecha FROM tokens_recuperacion ORDER BY id DESC LIMIT 1')[0];
    const dur = (new Date(enBD.expira.replace(' ', 'T')) - new Date(enBD.fecha.replace(' ', 'T'))) / 60000;
    log('RF20', 'Token guardado como hash y vence en 15 min', enBD.token_hash !== tok && enBD.token_hash.length === 64 && dur === 15, `token en BD ≠ token del correo; vigencia=${dur} min`);
    await p.goto(enlace);
    await p.fill('#password', 'debil'); await p.fill('#confirmar', 'debil');
    await Promise.all([p.waitForLoadState('load'), p.click('button[type=submit]')]);
    log('RF20', 'La nueva contraseña cumple la política', /mayúscula/.test(await p.textContent('form')), 'contraseña "debil" rechazada');
    await p.fill('#password', 'NuevaClave9'); await p.fill('#confirmar', 'NuevaClave9');
    await Promise.all([p.waitForLoadState('load'), p.click('button[type=submit]')]);
    log('RF20', 'Cambio de contraseña con el enlace', p.url().endsWith('login.php') && /tu contraseña cambió/.test(await p.textContent('body')), 'redirige a login');
    await login(p, 'carla@troqly.test', 'NuevaClave9');
    log('RF20', 'Entrar con la nueva contraseña', p.url().endsWith('index.php'), 'login con NuevaClave9');
    await p.goto(enlace);
    log('RF20', 'El enlace usado queda invalidado', /no es válido, ya se usó o ya venció/.test(await p.textContent('body')), 'reusar el enlace muestra error');
    const hash = require('crypto').createHash('sha256').update('a'.repeat(64)).digest('hex');
    sql("INSERT INTO tokens_recuperacion (usuario_id, token_hash, expira, usado, fecha) VALUES (?, ?, '2000-01-01 00:00:00', 0, '2000-01-01 00:00:00')", id('carla@troqly.test'), hash);
    await p.goto(B + 'restablecer.php?token=' + 'a'.repeat(64));
    log('RF20', 'Un enlace vencido no funciona', /no es válido/.test(await p.textContent('body')), 'token con expira en el pasado rechazado');
    const s = logSeg();
    log('RNF10', 'Recuperación y cambio registrados sin el token', /recuperacion_solicitada/.test(s) && /password_cambiado/.test(s) && !s.includes(tok), 'eventos presentes; el token no aparece en el log');
    await ctx.close();
    // Espera de 1 día después de cambiar la contraseña con un enlace
    const c2 = await nuevo(br);
    const tokensAntes = sql('SELECT COUNT(*) n FROM tokens_recuperacion WHERE usuario_id = ?', id('carla@troqly.test'))[0].n;
    const largoLog = fs.readFileSync(correoLog, 'utf8').length;
    await c2.p.goto(B + 'recuperar.php'); await c2.p.fill('#email', 'carla@troqly.test');
    await Promise.all([c2.p.waitForLoadState('load'), c2.p.click('button[type=submit]')]);
    const m3 = (await c2.p.textContent('.alerta-exito')).trim();
    const aviso = fs.readFileSync(correoLog, 'utf8').slice(largoLog);
    const manana = new Date(Date.now() + 86400e3 - 120e3);
    const fechaAviso = (aviso.match(/a partir del (\d\d\/\d\d\/\d{4}) a las (\d\d:\d\d)/) || []);
    log('RF20', 'Tras cambiar la contraseña, 1 día de espera para otro enlace', m3 === m1 && sql('SELECT COUNT(*) n FROM tokens_recuperacion WHERE usuario_id = ?', id('carla@troqly.test'))[0].n === tokensAntes && /Aún no puedes recuperar/.test(aviso) && !/restablecer\.php\?token=/.test(aviso) && !!fechaAviso[1], `sin enlace nuevo; en pantalla el mensaje de siempre; correo al dueño: "a partir del ${fechaAviso[1]} a las ${fechaAviso[2]}"`);
    sql("UPDATE limites SET fecha = '2000-01-01 00:00:00' WHERE clave = ?", 'restablecido:' + id('carla@troqly.test'));
    await c2.p.goto(B + 'recuperar.php'); await c2.p.fill('#email', 'carla@troqly.test');
    await Promise.all([c2.p.waitForLoadState('load'), c2.p.click('button[type=submit]')]);
    log('RF20', 'Pasado el día, la recuperación vuelve a funcionar', sql('SELECT COUNT(*) n FROM tokens_recuperacion WHERE usuario_id = ?', id('carla@troqly.test'))[0].n === tokensAntes + 1, 'se genera un enlace nuevo');
    // Límite de solicitudes: ahora se muestra el aviso
    sql("DELETE FROM limites WHERE clave LIKE 'recuperar_%'");
    for (let i = 0; i < 3; i++) { await c2.p.goto(B + 'recuperar.php'); await c2.p.fill('#email', 'nadie@troqly.test'); await Promise.all([c2.p.waitForLoadState('load'), c2.p.click('button[type=submit]')]); }
    await c2.p.goto(B + 'recuperar.php'); await c2.p.fill('#email', 'nadie@troqly.test');
    await Promise.all([c2.p.waitForLoadState('load'), c2.p.click('button[type=submit]')]);
    const lim = (await c2.p.textContent('.alerta-error').catch(() => '')).trim();
    const minLim = Number((lim.match(/Espera (\d+) minuto/) || [])[1]);
    log('RF20', 'Límite de solicitudes: se avisa cuánto esperar', /Ya pediste varios enlaces/.test(lim) && minLim >= 14 && minLim <= 15 && await c2.p.isVisible('#email'), `"${lim}"`);
    sql("DELETE FROM limites WHERE clave LIKE 'recuperar_%'");
    await c2.ctx.close();
  }

  // ======================================================== RF18 2FA
  {
    const { ctx, p } = await nuevo(br);
    await login(p, 'diego@troqly.test');
    await p.goto(B + 'seguridad_2fa.php');
    await p.waitForSelector('.qr-caja svg');
    const clave = (await p.textContent('.clave-2fa')).replace(/\s/g, '');
    const uri = await p.getAttribute('.qr-caja', 'data-otpauth');
    const qr = await p.$('.qr-caja');
    await qr.screenshot({ path: OUT + '/qr_2fa.png' });
    let decod = '';
    try { decod = execFileSync('python3', ['-c', "import cv2,sys;print(cv2.QRCodeDetector().detectAndDecode(cv2.imread(sys.argv[1]))[0])", OUT + '/qr_2fa.png']).toString().trim(); } catch (e) {}
    log('RF18', 'Código QR legible con la clave correcta', decod === uri && decod.includes('secret=' + clave), `QR decodificado con OpenCV = otpauth URI (${decod.slice(0, 40)}…)`);
    await p.fill('#codigo', '000000');
    await Promise.all([p.waitForLoadState('load'), p.click('main form button[type=submit]')]);
    log('RF18', 'Código incorrecto no activa 2FA', /no coincide/.test(await p.textContent('body')) && sql("SELECT usa_2fa FROM usuarios WHERE email='diego@troqly.test'")[0].usa_2fa === 0, 'sigue desactivado');
    await p.fill('#codigo', totp(clave));
    await Promise.all([p.waitForLoadState('load'), p.click('main form button[type=submit]')]);
    const fila = sql("SELECT usa_2fa, secreto_2fa FROM usuarios WHERE email='diego@troqly.test'")[0];
    log('RF18', 'Activación con código válido', fila.usa_2fa === 1 && p.url().endsWith('perfil.php'), 'usa_2fa=1');
    log('RNF03', 'Secreto 2FA cifrado en la BD', fila.secreto_2fa && !fila.secreto_2fa.includes(clave), 'secreto_2fa no contiene la clave en claro (AES-256-GCM)');
    await ctx.close();
    const c = await nuevo(br);
    await login(c.p, 'diego@troqly.test');
    log('RF18', 'Login pide el código', c.p.url().endsWith('login_2fa.php'), 'redirige a login_2fa.php');
    await c.p.goto(B + 'perfil.php');
    log('RF18', 'Sin código no hay sesión', c.p.url().includes('login.php'), 'perfil.php sigue pidiendo login');
    await login(c.p, 'diego@troqly.test');
    await c.p.fill('#codigo', '123456'); await Promise.all([c.p.waitForLoadState('load'), c.p.click('main form button[type=submit]')]);
    log('RF18', 'Código incorrecto rechazado', /no es válido/.test(await c.p.textContent('body')), 'mensaje de error');
    await sleep(31000 - (Date.now() % 30000)); // nuevo periodo para no reutilizar el de la activación
    const codigo = totp(clave);
    await c.p.fill('#codigo', codigo); await Promise.all([c.p.waitForLoadState('load'), c.p.click('main form button[type=submit]')]);
    log('RF18', 'Código vigente da acceso', c.p.url().endsWith('index.php'), 'sesión iniciada');
    await c.ctx.close();
    const d = await nuevo(br);
    await login(d.p, 'diego@troqly.test');
    await d.p.fill('#codigo', codigo); await Promise.all([d.p.waitForLoadState('load'), d.p.click('main form button[type=submit]')]);
    log('RF18', 'Un código ya usado no se puede reutilizar', d.p.url().endsWith('login_2fa.php'), 'mismo código rechazado en un segundo login');
    const viejo = totp(clave, -120);
    await d.p.fill('#codigo', viejo); await Promise.all([d.p.waitForLoadState('load'), d.p.click('main form button[type=submit]')]);
    log('RF18', 'Código vencido rechazado', d.p.url().endsWith('login_2fa.php'), 'código de hace 2 minutos rechazado');
    await d.ctx.close();
    const e = await nuevo(br);
    await login(e.p, 'diego@troqly.test');
    await sleep(31000 - (Date.now() % 30000));
    await e.p.fill('#codigo', totp(clave)); await Promise.all([e.p.waitForLoadState('load'), e.p.click('main form button[type=submit]')]);
    await e.p.goto(B + 'seguridad_2fa.php');
    await e.p.fill('#password', 'Equivocada1'); await Promise.all([e.p.waitForLoadState('load'), e.p.click('main form button[type=submit]')]);
    const sigue = sql("SELECT usa_2fa FROM usuarios WHERE email='diego@troqly.test'")[0].usa_2fa;
    await e.p.fill('#password', 'Troqly2026'); await Promise.all([e.p.waitForLoadState('load'), e.p.click('main form button[type=submit]')]);
    const fin = sql("SELECT usa_2fa, secreto_2fa FROM usuarios WHERE email='diego@troqly.test'")[0];
    log('RF18', 'Desactivar exige la contraseña', sigue === 1 && fin.usa_2fa === 0 && fin.secreto_2fa === null, 'contraseña incorrecta: sigue activo; correcta: desactivado');
    await e.ctx.close();
  }

  // ======================================================== Sesiones principales
  const A = await nuevo(br); await login(A.p, 'ana@troqly.test');
  const Bt = await nuevo(br); await login(Bt.p, 'beto@troqly.test');
  const Adm = await nuevo(br); await login(Adm.p, 'admin@troqly.test');
  const idAna = id('ana@troqly.test'), idBeto = id('beto@troqly.test');

  // ======================================================== RF06 Listado
  {
    await A.p.goto(B + 'index.php');
    const tarjetas = await A.p.$$eval('article[data-producto]', a => a.map(x => ({ img: !!x.querySelector('img'), txt: x.innerText })));
    const completo = tarjetas.every(t => t.img && /Por /.test(t.txt) && /\d{2}\/\d{2}\/\d{4}/.test(t.txt));
    log('RF06', 'Tarjetas con foto, título, categoría, fecha y dueño', tarjetas.length === 12 && completo, `${tarjetas.length} tarjetas en la página 1 (12 por página)`);
    const html = await A.p.content();
    log('RF06', 'Sin correos ni teléfonos en el listado', !/@troqly\.test|44200000\d\d/.test(html), 'el HTML no contiene correos ni teléfonos');
    const ids = await A.p.$$eval('article[data-producto]', a => a.map(x => Number(x.dataset.producto)));
    log('RF06', 'Orden del más reciente al más antiguo', ids[0] === 15 && ids[1] === 14, `primeros ids: ${ids.slice(0, 3).join(', ')}`);
    await A.p.goto(B + 'index.php?pagina=2');
    const p2 = await A.p.$$eval('article[data-producto]', a => a.length);
    log('RF06', 'Paginación', p2 === 3, `página 2: ${p2} artículos`);
    await A.p.goto(B + 'index.php?pagina=abc');
    log('RF06', 'Parámetro de página inválido no rompe la página', (await A.p.$$('article')).length > 0, 'pagina=abc muestra la página 1');
  }

  // ======================================================== RF07 Búsqueda
  {
    await A.p.goto(B + 'index.php?q=libro');
    const t = await A.p.$$eval('article h3', h => h.map(x => x.textContent.toLowerCase()));
    log('RF07', 'Búsqueda por texto', t.length === 2 && t.every(x => x.includes('libro')), `"libro" → ${t.length} resultados: ${t.join(' | ')}`);
    await A.p.goto(B + 'index.php?q=' + encodeURIComponent('Dolores Hidalgo'));
    log('RF07', 'Búsqueda en la descripción', (await A.p.$$eval('article h3', h => h.map(x => x.textContent))).join() === 'Taza de cerámica artesanal', 'encuentra la taza por su descripción');
    await A.p.goto(B + 'index.php?categoria=' + encodeURIComponent('Electrónica'));
    const cats = await A.p.$$eval('article span.absolute', s => s.map(x => x.textContent.trim()));
    log('RF07', 'Filtro por categoría', cats.length === 4 && cats.every(c => c === 'Electrónica'), `Electrónica → ${cats.length}`);
    await A.p.goto(B + 'index.php?q=libro&categoria=Hogar');
    log('RF07', 'Sin resultados muestra aviso', !!(await A.p.$('[data-sin-resultados]')), 'aviso "No encontramos artículos…"');
    await A.p.goto(B + 'index.php?q=%25');
    log('RF07', 'Comodín % se trata como texto', !!(await A.p.$('[data-sin-resultados]')), '"%" no devuelve todo el catálogo');
    const antesLog = logAtaques().length;
    const rq = await A.p.goto(B + 'index.php?q=' + encodeURIComponent('<script>window.__q=1</script>'));
    const lineaQ = logAtaques().slice(antesLog);
    log('RNF12', 'XSS en la búsqueda: petición detenida con error genérico', rq.status() === 400 && /No pudimos procesar tu solicitud/.test(await A.p.textContent('body')) && !(await A.p.evaluate(() => window.__q === 1)), `HTTP ${rq.status()}, sin resultados ni detalles técnicos`);
    log('RNF12', 'El intento queda en logs/security.log', /IP=127\.0\.0\.1 \| GET \/index\.php \| Motivo: XSS\/HTML - etiqueta HTML peligrosa \| Campo: q/.test(lineaQ), lineaQ.trim().slice(0, 140));
    await A.p.goto(B + 'index.php?q=' + encodeURIComponent('<b>libro</b>'));
    log('RNF01', 'HTML no peligroso en la búsqueda se muestra escapado', (await A.p.inputValue('#q')) === '<b>libro</b>', 'el término <b>libro</b> aparece como texto en el buscador');
    await A.p.goto(B + 'index.php?categoria=Inventada');
    log('RF07', 'Categoría fuera del catálogo se ignora', (await A.p.$$('article')).length === 12, 'muestra el listado completo');
  }

  // ======================================================== RF03 / RF04 Publicar y editar
  {
    await A.p.goto(B + 'publicar.php');
    await A.p.fill('#titulo', 'Prueba sin foto'); await A.p.selectOption('#categoria', 'Hogar');
    await A.p.click('main form button[type=submit]');
    await sleep(300);
    log('RF03', 'El navegador impide publicar sin foto', A.p.url().endsWith('publicar.php') && await A.p.isVisible('#error_foto'), 'aviso "La foto es obligatoria" sin enviar');
    const urlOk = 'https://res.cloudinary.com/dqwj2o5wx/image/upload/v1/troqly/prueba.jpg';
    const casos = [
      ['sin foto', { titulo: 'Sin foto', categoria: 'Hogar', descripcion: '', imagen_url: '' }, /foto es obligatoria/],
      ['foto de otro dominio', { titulo: 'Otro dominio', categoria: 'Hogar', descripcion: '', imagen_url: 'https://ejemplo.test/a.jpg' }, /Subir foto/],
      ['foto de otra cuenta de Cloudinary', { titulo: 'Otra cuenta', categoria: 'Hogar', descripcion: '', imagen_url: 'https://res.cloudinary.com/otra/image/upload/a.jpg' }, /Subir foto/],
      ['URL con comillas (XSS)', { titulo: 'XSS', categoria: 'Hogar', descripcion: '', imagen_url: urlOk + '" onerror="alert(1)' }, /No pudimos procesar/],
      ['<script> en la descripción', { titulo: 'Con script', categoria: 'Hogar', descripcion: 'Hola <script>window.__d=1</script>', imagen_url: urlOk }, /No pudimos procesar/],
      ['formato GIF', { titulo: 'GIF', categoria: 'Hogar', descripcion: '', imagen_url: 'https://res.cloudinary.com/dqwj2o5wx/image/upload/a.gif' }, /Subir foto/],
      ['categoría inventada', { titulo: 'Categoría', categoria: 'Inventada', descripcion: '', imagen_url: urlOk }, /categoría de la lista/],
      ['título de 151 caracteres', { titulo: 'x'.repeat(151), categoria: 'Hogar', descripcion: '', imagen_url: urlOk }, /entre 3 y 150/],
      ['título vacío', { titulo: '', categoria: 'Hogar', descripcion: '', imagen_url: urlOk }, /entre 3 y 150/],
      ['descripción de 1001 caracteres', { titulo: 'Larga', categoria: 'Hogar', descripcion: 'x'.repeat(1001), imagen_url: urlOk }, /1000 caracteres/],
    ];
    const antes = sql('SELECT COUNT(*) n FROM productos')[0].n;
    for (const [n, d, re] of casos) {
      const r = await postForm(A.p, 'publicar.php', d);
      log('RF03', 'Validación en servidor: ' + n, re.test(r.html), re.test(r.html) ? 'rechazado con mensaje' : 'NO rechazado');
    }
    log('RF03', 'Ningún artículo inválido guardado', sql('SELECT COUNT(*) n FROM productos')[0].n === antes, `productos: ${antes} → ${sql('SELECT COUNT(*) n FROM productos')[0].n}`);
    const sinT = await postForm(A.p, 'publicar.php', { titulo: 'Sin token', categoria: 'Hogar', descripcion: '', imagen_url: urlOk }, false);
    log('RNF01', 'CSRF: publicar sin token', sinT.status === 400, `HTTP ${sinT.status}`);
    const ok = await postForm(A.p, 'publicar.php', { titulo: 'Bicicleta <b>rodada 26</b>', categoria: 'Otros', descripcion: 'Con "comillas" & <i>cursiva</i>', imagen_url: urlOk });
    const nuevoId = sql("SELECT id FROM productos WHERE titulo LIKE 'Bicicleta%'")[0].id;
    const fila = sql('SELECT estado_publicacion, aprobado_por_id FROM productos WHERE id = ?', nuevoId)[0];
    await A.p.goto(B + 'index.php');
    log('RF21', 'Un artículo nuevo queda pendiente y no se muestra', fila.estado_publicacion === 'pendiente' && fila.aprobado_por_id === null && !(await A.p.$(`article[data-producto="${nuevoId}"]`)) && /en revisión/.test(ok.html), 'estado_publicacion=pendiente; fuera de los artículos disponibles; aviso "Está en revisión"');
    await A.p.goto(B + 'perfil.php');
    log('RF21', 'El dueño ve la insignia "En revisión"', !!(await A.p.$(`[data-mi-producto="${nuevoId}"] [data-estado-publicacion=pendiente]`)), 'insignia en Mi perfil');
    const prop = await postForm(Bt.p, 'proponer.php?producto=' + nuevoId, {});
    log('RF21', 'No se puede proponer trueque sobre un artículo pendiente', /ya no está disponible/.test(prop.html) && prop.url.endsWith('index.php'), 'redirige con aviso');
    const ataque = await postForm(Bt.p, 'admin/index.php', { accion: 'aprobar', id: nuevoId, vista: 'aprobaciones' });
    log('RF21', 'Solo un administrador puede aprobar (validado en servidor)', ataque.status === 403 && sql('SELECT estado_publicacion FROM productos WHERE id = ?', nuevoId)[0].estado_publicacion === 'pendiente', `usuario normal → HTTP ${ataque.status}; sigue pendiente`);
    await Adm.p.goto(B + 'admin/index.php');
    const badgeAdm = await Adm.p.textContent('[data-badge=aprobaciones]');
    log('RF21', 'El panel abre en Aprobaciones con el artículo pendiente', (await Adm.p.getAttribute(`tr[data-aprobacion="${nuevoId}"]`, 'data-estado')) === 'pendiente' && Number(badgeAdm) >= 1, `fila pendiente visible; contador del menú=${badgeAdm}`);
    await Promise.all([Adm.p.waitForLoadState('load'), Adm.p.click(`tr[data-aprobacion="${nuevoId}"] button[value=aprobar]`)]);
    const ap = sql('SELECT estado_publicacion, aprobado_por_id, aprobado_por_nombre, fecha_aprobacion FROM productos WHERE id = ?', nuevoId)[0];
    const segAp = Math.abs((new Date(ap.fecha_aprobacion.replace(' ', 'T')) - new Date()) / 1000);
    log('RF21', 'Aprobar guarda ID, nombre del administrador y fecha', ap.estado_publicacion === 'aprobado' && ap.aprobado_por_id === 1 && ap.aprobado_por_nombre === 'Administración Troqly' && segAp < 60, `aprobado_por_id=${ap.aprobado_por_id}, aprobado_por_nombre="${ap.aprobado_por_nombre}", fecha_aprobacion=${ap.fecha_aprobacion}`);
    const revision = await Adm.p.textContent(`tr[data-aprobacion="${nuevoId}"] [data-revision]`);
    log('RF21', 'El panel muestra quién aprobó y cuándo', /Aprobó: Administración Troqly \(ID 1\)/.test(revision.replace(/\s+/g, ' ')) && revision.includes(ap.fecha_aprobacion.slice(11, 16)), revision.replace(/\s+/g, ' ').trim());
    await Adm.p.screenshot({ path: OUT + '/admin_aprobaciones.png', fullPage: true });
    await A.p.goto(B + 'index.php');
    const primera = await A.p.$eval('article h3', h => h.textContent.trim());
    log('RF03', 'Publicación aprobada aparece primero en el listado', primera === 'Bicicleta <b>rodada 26</b>', `título mostrado como texto: "${primera}"`);
    log('RF21', 'El dueño recibe aviso de aprobación en el chat', sql("SELECT COUNT(*) n FROM mensajes_chat WHERE usuario_id_destinatario = ? AND tipo = 'sistema' AND contenido LIKE '%fue aprobado%'", idAna)[0].n === 1, 'mensaje de sistema "Tu artículo … fue aprobado"');
    // Rechazo con motivo
    await postForm(A.p, 'publicar.php', { titulo: 'Silla plegable', categoria: 'Hogar', descripcion: 'Una pata floja', imagen_url: urlOk });
    const sillaId = sql("SELECT id FROM productos WHERE titulo = 'Silla plegable'")[0].id;
    const sinMotivo = await postForm(Adm.p, 'admin/index.php', { accion: 'rechazar', id: sillaId, vista: 'aprobaciones', motivo: '' });
    log('RF21', 'Rechazar exige un motivo', /motivo del rechazo/.test(sinMotivo.html) && sql('SELECT estado_publicacion FROM productos WHERE id = ?', sillaId)[0].estado_publicacion === 'pendiente', 'sin motivo no se rechaza');
    await Adm.p.goto(B + 'admin/index.php?vista=aprobaciones');
    await Adm.p.fill(`tr[data-aprobacion="${sillaId}"] input[name=motivo]`, 'La foto no corresponde al artículo');
    await Promise.all([Adm.p.waitForLoadState('load'), Adm.p.click(`tr[data-aprobacion="${sillaId}"] button[value=rechazar]`)]);
    const re = sql('SELECT estado_publicacion, rechazado_por_id, motivo_rechazo FROM productos WHERE id = ?', sillaId)[0];
    await A.p.goto(B + 'perfil.php');
    const motivoVisto = await A.p.textContent(`[data-mi-producto="${sillaId}"]`);
    log('RF21', 'Rechazar guarda admin, motivo y el dueño lo ve', re.estado_publicacion === 'rechazado' && re.rechazado_por_id === 1 && /La foto no corresponde/.test(motivoVisto), `estado=rechazado; motivo visible en Mi perfil`);

    await Bt.p.goto(B + 'publicar.php?id=' + nuevoId);
    log('RF04', 'Otro usuario no puede abrir la edición', Bt.p.url().endsWith('index.php') && /Solo puedes editar/.test(await Bt.p.textContent('body')), 'redirigido con aviso');
    const r = await postForm(Bt.p, 'publicar.php', { product_id: nuevoId, titulo: 'HACKEADO', categoria: 'Otros', descripcion: '', imagen_url: urlOk });
    log('RF04', 'Otro usuario no puede editar por POST directo', sql('SELECT titulo FROM productos WHERE id = ?', nuevoId)[0].titulo !== 'HACKEADO', 'título sin cambios');
    await A.p.goto(B + 'publicar.php?id=' + nuevoId);
    await A.p.fill('#titulo', 'Bicicleta rodada 26');
    await Promise.all([A.p.waitForLoadState('load'), A.p.click('main form button[type=submit]')]);
    log('RF04', 'El dueño edita su publicación', sql('SELECT titulo FROM productos WHERE id = ?', nuevoId)[0].titulo === 'Bicicleta rodada 26', 'título actualizado');
    const ed = sql('SELECT estado_publicacion, aprobado_por_id, aprobado_por_nombre, fecha_aprobacion FROM productos WHERE id = ?', nuevoId)[0];
    await A.p.goto(B + 'index.php');
    log('RF21', 'Editar un artículo aprobado lo regresa a pendiente', ed.estado_publicacion === 'pendiente' && ed.aprobado_por_id === null && ed.aprobado_por_nombre === null && ed.fecha_aprobacion === null && !(await A.p.$(`article[data-producto="${nuevoId}"]`)), 'pendiente, datos de aprobación borrados y fuera del listado');
    await A.p.goto(B + 'publicar.php?id=1');
    await A.p.fill('#descripcion', 'Edición sin cambiar la foto');
    await Promise.all([A.p.waitForLoadState('load'), A.p.click('main form button[type=submit]')]);
    log('RF04', 'Editar sin cambiar la foto conserva la foto existente', sql('SELECT descripcion FROM productos WHERE id = 1')[0].descripcion === 'Edición sin cambiar la foto', 'guardado');
    // El administrador vuelve a aprobar ambos para que las pruebas siguientes los usen.
    for (const pid of [1, nuevoId]) {
      await Adm.p.goto(B + 'admin/index.php?vista=aprobaciones');
      await Promise.all([Adm.p.waitForLoadState('load'), Adm.p.click(`tr[data-aprobacion="${pid}"] button[value=aprobar]`)]);
    }
    log('RF21', 'Reaprobación desde el panel', sql("SELECT COUNT(*) n FROM productos WHERE id IN (1, ?) AND estado_publicacion = 'aprobado'", nuevoId)[0].n === 2, 'artículos 1 y ' + nuevoId + ' aprobados de nuevo');
  }

  // ======================================================== RF05 / RF08 Perfil
  {
    await A.p.goto(B + 'perfil.php');
    await A.p.goto(B + 'perfil.php?toggle_status=1');
    log('RF05', 'El enlace GET antiguo no cambia nada', sql('SELECT disponible FROM productos WHERE id = 1')[0].disponible === 1, 'perfil.php?toggle_status=1 ignorado');
    const atk = await A.ctx.newPage();
    await atk.setContent(`<form id=f method=post action="${B}perfil.php"><input name=accion value=disponibilidad><input name=producto_id value=1></form>`);
    await Promise.all([atk.waitForLoadState('load'), atk.evaluate(() => document.getElementById('f').submit())]);
    await atk.close();
    log('RNF01', 'CSRF: formulario de otro sitio no cambia disponibilidad', sql('SELECT disponible FROM productos WHERE id = 1')[0].disponible === 1, 'sin token → 400');
    await postForm(Bt.p, 'perfil.php', { accion: 'disponibilidad', producto_id: 1 });
    log('RF05', 'No se puede cambiar un artículo ajeno', sql('SELECT disponible FROM productos WHERE id = 1')[0].disponible === 1, 'Beto no cambió el artículo 1 de Ana');
    A.p.once('dialog', d => d.accept());
    await A.p.goto(B + 'perfil.php');
    await Promise.all([A.p.waitForLoadState('load'), A.p.click('[data-mi-producto="2"] form button')]);
    await A.p.goto(B + 'index.php');
    const visible = await A.p.$('article[data-producto="2"]');
    log('RF05', 'No disponible desaparece del listado', sql('SELECT disponible FROM productos WHERE id = 2')[0].disponible === 0 && !visible, 'artículo 2 oculto del listado');
    await A.p.goto(B + 'perfil.php');
    await Promise.all([A.p.waitForLoadState('load'), A.p.click('[data-mi-producto="2"] form button')]);
    log('RF05', 'Se puede volver a activar', sql('SELECT disponible FROM productos WHERE id = 2')[0].disponible === 1, 'disponible=1');

    await A.p.fill('#nombre', 'Ana María López'); await A.p.fill('#telefono', '4421234567');
    await Promise.all([A.p.waitForLoadState('load'), A.p.click('#datos button[type=submit]')]);
    await A.p.goto(B + 'index.php?q=taza');
    log('RF08', 'Editar nombre y teléfono se refleja en el listado', /Ana María López/.test(await A.p.textContent('article')) && sql('SELECT telefono FROM usuarios WHERE id = ?', idAna)[0].telefono === '4421234567', 'nombre nuevo visible en la tarjeta');
    const malo = await postForm(A.p, 'perfil.php', { accion: 'datos', nombre: 'A', telefono: '12' });
    log('RF08', 'Datos inválidos rechazados', /2 a 100/.test(malo.html) && /10 dígitos/.test(malo.html), 'nombre y teléfono inválidos');
    await A.p.goto(B + 'perfil.php');
    log('RF08', 'Sección de configuración (avisos y 2FA)', !!(await A.p.$('[data-interruptor=avisos]')) && !!(await A.p.$('a[href="seguridad_2fa.php"]')), 'interruptor de avisos y enlace a 2FA');
  }

  // ======================================================== RF09 Chat
  {
    await A.p.goto(B + 'chat.php');
    const modal = await A.p.$eval('#modal-usuarios', m => getComputedStyle(m).display);
    log('RF09', 'El buscador no aparece al cargar', modal === 'none', `display=${modal}`);
    log('RF09', 'Sin estado "En línea" falso', !/En línea/.test(await A.p.content()), 'texto ausente');
    const busq = await api(A.p, 'GET', '?action=buscar_usuarios&q=Beto');
    log('RNF02', 'El buscador no devuelve correos', busq.json.usuarios.length === 1 && !/@/.test(busq.txt), busq.txt.slice(0, 80));
    const porCorreo = await api(A.p, 'GET', '?action=buscar_usuarios&q=beto%40troqly');
    log('RNF02', 'No se puede buscar por correo', porCorreo.json.usuarios.length === 0, 'búsqueda por correo sin resultados');
    log('RF09', 'La API responde JSON', /application\/json/.test(busq.ctype), busq.ctype);
    const largo = await api(A.p, 'POST', '', { action: 'enviar_mensaje', usuario_id_destinatario: idBeto, contenido: 'x'.repeat(501) });
    const justo = await api(A.p, 'POST', '', { action: 'enviar_mensaje', usuario_id_destinatario: idBeto, contenido: 'ñ'.repeat(500) });
    log('RF09', 'Límite de 500 caracteres en servidor', largo.status === 400 && justo.status === 200, `501 → ${largo.status}; 500 (con ñ) → ${justo.status}`);
    log('RF09', 'Límite de 500 en el cuadro de texto', await A.p.getAttribute('#message-input', 'maxlength') === '500', 'maxlength=500');
    const vacio = await api(A.p, 'POST', '', { action: 'enviar_mensaje', usuario_id_destinatario: idBeto, contenido: '   ' });
    const ami = await api(A.p, 'POST', '', { action: 'enviar_mensaje', usuario_id_destinatario: idAna, contenido: 'hola' });
    const fant = await api(A.p, 'POST', '', { action: 'enviar_mensaje', usuario_id_destinatario: 9999, contenido: 'hola' });
    log('RF09', 'Rechaza vacío, a sí mismo e inexistente', vacio.status === 400 && ami.status === 400 && fant.status === 400, `vacío=${vacio.status}, a sí mismo=${ami.status}, inexistente=${fant.status}`);
    const sinTok = await api(A.p, 'POST', '', { action: 'enviar_mensaje', usuario_id_destinatario: idBeto, contenido: 'hola' }, false);
    const porGet = await api(A.p, 'GET', `?action=enviar_mensaje&usuario_id_destinatario=${idBeto}&contenido=hola`);
    log('RNF01', 'CSRF y método en el chat', sinTok.status === 400 && porGet.status === 405, `sin token=${sinTok.status}; por GET=${porGet.status}`);

    await Bt.p.goto(B + 'chat.php?usuario_id_destinatario=' + idAna);
    await Bt.p.waitForSelector('#chat-activo:not(.hidden)');
    await A.p.goto(B + 'chat.php?usuario_id_destinatario=' + idBeto);
    await A.p.waitForSelector('#chat-activo:not(.hidden)');
    await sleep(500);
    const t0 = Date.now();
    await Bt.p.fill('#message-input', 'Hola Ana, ¿sigue disponible?');
    await Bt.p.press('#message-input', 'Enter');
    await A.p.waitForFunction(() => document.getElementById('messages-container').innerText.includes('¿sigue disponible?'), null, { timeout: 8000 });
    const ms = Date.now() - t0;
    log('RF09', 'Enter envía y el mensaje llega en menos de 2 s', ms < 2000, `${ms} ms`);
    await Bt.p.route('**/api/chat_handler.php', ruta => ruta.request().method() === 'POST' && (ruta.request().postData() || '').includes('enviar_mensaje') ? ruta.abort() : ruta.continue());
    await Bt.p.fill('#message-input', 'Mensaje sin red');
    await Bt.p.press('#message-input', 'Enter');
    await Bt.p.waitForSelector('.message-error', { timeout: 5000 }).catch(() => {});
    const err = await Bt.p.$eval('.message-error', el => el.innerText).catch(() => '');
    log('RF09', 'Sin red se marca "Mensaje pendiente de envío"', /Mensaje pendiente de envío/.test(err) && /Reintentar/.test(err), `"${err.replace(/\n/g, ' ')}"`);
    await Bt.p.screenshot({ path: OUT + '/chat_pendiente.png' });
    await Bt.p.unroute('**/api/chat_handler.php');
    await Bt.p.click('.message-reintentar');
    await A.p.waitForFunction(() => document.getElementById('messages-container').innerText.includes('Mensaje sin red'), null, { timeout: 6000 }).catch(() => {});
    log('RF09', 'Reintentar entrega el mensaje', await A.p.evaluate(() => document.getElementById('messages-container').innerText.includes('Mensaje sin red')) && !(await Bt.p.$('.message-error')), 'llega al receptor y desaparece el error');
    const hora = await A.p.$eval('.message-received .message-time', e => e.textContent);
    log('RF14', 'Hora en formato HH:MM', /^\d{2}:\d{2}$/.test(hora), hora);
    const sinLeer = sql('SELECT COUNT(*) n FROM mensajes_chat WHERE usuario_id_destinatario = ? AND usuario_id_remitente = ? AND leido = 0', idAna, idBeto)[0].n;
    log('RF09', 'Los mensajes vistos se marcan como leídos', sinLeer === 0, `sin leer de Beto para Ana con la conversación abierta: ${sinLeer} (los avisos del administrador siguen sin leer porque esa conversación no está abierta)`);
  }

  // ======================================================== XSS en el chat (los 4 puntos de la auditoría) + escape al guardar
  {
    const { ctx, p } = await nuevo(br);
    await p.goto(B + 'registro.php');
    const antesReg = logAtaques().length;
    const rr = await postForm(p, 'registro.php', { nombre: '<img src=x onerror=window.__n=1>', email: 'xss0@troqly.test', telefono: '4421112233', password: 'Segura123', confirmar: 'Segura123', terminos: '1' });
    log('RNF12', 'Nombre con <img onerror> rechazado al registrarse', rr.status === 400 && sql("SELECT COUNT(*) n FROM usuarios WHERE email = 'xss0@troqly.test'")[0].n === 0 && /POST \/registro\.php \| Motivo: XSS\/HTML/.test(logAtaques().slice(antesReg)), `HTTP ${rr.status}; cuenta no creada; registrado en security.log`);
    await postForm(p, 'registro.php', { nombre: '<b>Equis</b> & "Co"', email: 'xss@troqly.test', telefono: '4421112233', password: 'Segura123', confirmar: 'Segura123', terminos: '1' });
    await login(p, 'xss@troqly.test', 'Segura123');
    await p.goto(B + 'chat.php');
    const idX = id('xss@troqly.test');
    const original = `<b>hola</b> & "comillas" 'simples'`;
    const env = await api(p, 'POST', '', { action: 'enviar_mensaje', usuario_id_destinatario: idAna, contenido: original });
    const guardado = sql('SELECT contenido FROM mensajes_chat WHERE id = ?', env.json.mensaje.id)[0].contenido;
    log('RNF01', 'El chat guarda el mensaje ya escapado', guardado === '&lt;b&gt;hola&lt;/b&gt; &amp; &quot;comillas&quot; &#039;simples&#039;', `en la BD: ${guardado}`);
    const antesChat = logAtaques().length;
    const mala = await api(p, 'POST', '', { action: 'enviar_mensaje', usuario_id_destinatario: idAna, contenido: '<img src=x onerror=window.__m=1>' });
    const malaSc = await api(p, 'POST', '', { action: 'enviar_mensaje', usuario_id_destinatario: idAna, contenido: 'mira <ScRiPt>alert(1)</sCrIpT>' });
    log('RNF12', 'Mensajes con etiquetas peligrosas se rechazan', mala.status === 400 && malaSc.status === 400 && mala.json && /No pudimos procesar/.test(mala.json.error) && sql("SELECT COUNT(*) n FROM mensajes_chat WHERE contenido LIKE '%onerror%' OR contenido LIKE '%cript%'")[0].n === 0, `HTTP ${mala.status}/${malaSc.status}, JSON genérico, nada guardado`);
    log('RNF12', 'Intento en el chat registrado con ruta de la API', (logAtaques().slice(antesChat).match(/POST \/api\/chat_handler\.php \| Motivo: XSS\/HTML/g) || []).length === 2, 'dos líneas en security.log');
    await A.p.goto(B + 'chat.php'); await sleep(1200);
    const previa = await A.p.textContent(`[data-user-id="${idX}"] .contact-last-message`);
    await A.p.click(`[data-user-id="${idX}"]`); await sleep(1200);
    const burbuja = await A.p.$$eval('.message-received .message-content', b => b.map(x => x.textContent).pop());
    await A.p.click('#btn-nuevo-chat'); await A.p.fill('#search-usuarios', 'Equis'); await sleep(900);
    const x = await A.p.evaluate(() => [window.__n === 1, window.__m === 1, !!document.querySelector('.message-content b, .contact-item b, #chat-nombre b')]);
    const visibleNombre = await A.p.textContent('#chat-nombre');
    log('RNF01', 'El chat decodifica y muestra el texto tal cual (sin interpretar HTML)', burbuja === original && previa === original.slice(0, 40) && visibleNombre.includes('<b>Equis</b>') && !x[0] && !x[1] && !x[2], `burbuja: ${burbuja} · vista previa: ${previa}`);
    await A.p.keyboard.press('Escape');
    let alerta = '';
    A.p.once('dialog', d => { alerta = d.message(); d.accept(); });
    const enviadosAntes = sql('SELECT COUNT(*) n FROM mensajes_chat')[0].n;
    await A.p.fill('#message-input', 'hola <script>alert(1)</script>');
    await A.p.keyboard.press('Enter'); await sleep(600);
    log('RNF12', 'El chat avisa en el navegador antes de enviar <script>', /no permitido/.test(alerta) && sql('SELECT COUNT(*) n FROM mensajes_chat')[0].n === enviadosAntes, `alerta: "${alerta}"`);
    await A.p.fill('#message-input', '');
    await ctx.close();
  }

  // ======================================================== RF14 Historial
  {
    const ins = `INSERT INTO mensajes_chat (usuario_id_remitente, usuario_id_destinatario, tipo, contenido, fecha_envio, leido) VALUES (?, ?, 'texto', ?, ?, 1)`;
    const idCarla = id('carla@troqly.test');
    sql(ins, idCarla, idAna, 'mensaje de ayer', '2026-11-04 10:15:00');
    for (let i = 1; i <= 120; i++) sql(ins, i % 2 ? idCarla : idAna, i % 2 ? idAna : idCarla, 'h' + i, '2026-11-05 12:00:00');
    await A.p.goto(B + 'chat.php?usuario_id_destinatario=' + idCarla);
    await A.p.waitForFunction(() => document.querySelectorAll('#messages-container .message').length > 0);
    const textos = await A.p.$$eval('#messages-container .message-content', l => l.map(x => x.textContent));
    log('RF14', 'Carga inicial: los 50 más recientes en orden', textos.length === 50 && textos[0] === 'h71' && textos[49] === 'h120', `${textos.length} mensajes: ${textos[0]} … ${textos[49]} (todos con la misma fecha y hora)`);
    await A.p.evaluate(() => { document.getElementById('messages-container').scrollTop = 0; });
    await A.p.waitForFunction(() => document.querySelectorAll('#messages-container .message').length === 100, null, { timeout: 5000 }).catch(() => {});
    const t2 = await A.p.$$eval('#messages-container .message-content', l => l.map(x => x.textContent));
    log('RF14', 'Al subir carga los 50 anteriores', t2.length === 100 && t2[0] === 'h21' && t2[99] === 'h120', `${t2.length} mensajes: ${t2[0]} … ${t2[99]}`);
    await A.p.evaluate(() => { document.getElementById('messages-container').scrollTop = 0; });
    await A.p.waitForFunction(() => document.querySelectorAll('#messages-container .message').length === 121, null, { timeout: 5000 }).catch(() => {});
    const t3 = await A.p.$$eval('#messages-container .message', l => l.map(x => x.innerText));
    log('RF14', 'Mensaje de otro día muestra la fecha', t3.length === 121 && /04\/11\/2026 10:15/.test(t3[0]) && !(await A.p.$('.cargar-anteriores')), `primer mensaje: "${t3[0].replace(/\n/g, ' ')}"; sin más mensajes por cargar`);
    sql(ins, idCarla, idAna, 'h121 nuevo', '2026-11-05 12:00:00');
    await A.p.waitForFunction(() => document.getElementById('messages-container').innerText.includes('h121 nuevo'), null, { timeout: 5000 }).catch(() => {});
    log('RF14', 'Pasados 50 mensajes siguen llegando los nuevos', await A.p.evaluate(() => document.getElementById('messages-container').innerText.includes('h121 nuevo')), 'mensaje 122 visible (antes se congelaba)');
    await A.p.screenshot({ path: OUT + '/chat_historial.png' });
  }

  // ======================================================== RF15 Fotos en el chat
  {
    const url = 'https://res.cloudinary.com/dqwj2o5wx/image/upload/v1/troqly/chat_estado.png';
    const ok = await api(Bt.p, 'POST', '', { action: 'enviar_mensaje', usuario_id_destinatario: idAna, tipo: 'imagen', imagen_url: url });
    const gif = await api(Bt.p, 'POST', '', { action: 'enviar_mensaje', usuario_id_destinatario: idAna, tipo: 'imagen', imagen_url: url.replace('.png', '.gif') });
    const otro = await api(Bt.p, 'POST', '', { action: 'enviar_mensaje', usuario_id_destinatario: idAna, tipo: 'imagen', imagen_url: 'https://ejemplo.test/a.png' });
    log('RF15', 'Solo JPG/PNG de la cuenta del proyecto', ok.status === 200 && gif.status === 400 && otro.status === 400, `png=${ok.status}, gif=${gif.status}, otro dominio=${otro.status}`);
    await A.p.goto(B + 'chat.php?usuario_id_destinatario=' + idBeto);
    await A.p.waitForSelector('.message-imagen', { timeout: 5000 }).catch(() => {});
    log('RF15', 'La foto se muestra en la conversación y abre en grande', await A.p.$eval('.message-imagen', i => i.src.endsWith('chat_estado.png') && i.parentElement.target === '_blank').catch(() => false), 'img enlazada con target=_blank');
    await Bt.p.goto(B + 'chat.php?usuario_id_destinatario=' + idAna);
    await Bt.p.waitForSelector('#chat-activo:not(.hidden)');
    await Bt.p.evaluate(() => {
      window.cloudinary = { createUploadWidget: (cfg, cb) => ({ open: () => { window.__cfg = cfg; cb(null, { event: 'success', info: { secure_url: 'https://res.cloudinary.com/dqwj2o5wx/image/upload/v2/troqly/previa.jpg', format: 'jpg', bytes: 120000 } }); } }) };
    });
    await Bt.p.click('#btn-foto');
    const previa = await Bt.p.isVisible('#foto-previa');
    const cfg = await Bt.p.evaluate(() => window.__cfg);
    log('RF15', 'Vista previa antes de enviar y límites del widget', previa && cfg.maxFileSize === 5242880 && cfg.clientAllowedFormats.join() === 'jpg,jpeg,png', `miniatura visible; widget: ${cfg.clientAllowedFormats.join('/')} y ${cfg.maxFileSize} bytes`);
    await Bt.p.click('#foto-enviar');
    await sleep(800);
    log('RF15', 'Confirmar envía la foto', sql("SELECT COUNT(*) n FROM mensajes_chat WHERE imagen_url LIKE '%previa.jpg'")[0].n === 1, 'mensaje tipo imagen guardado');
  }

  // ======================================================== RF17 Escribiendo
  {
    await A.p.goto(B + 'chat.php?usuario_id_destinatario=' + idBeto);
    await A.p.waitForSelector('#chat-activo:not(.hidden)');
    await Bt.p.goto(B + 'chat.php?usuario_id_destinatario=' + idAna);
    await Bt.p.waitForSelector('#chat-activo:not(.hidden)');
    await sleep(500);
    const t0 = Date.now();
    await Bt.p.type('#message-input', 'Estoy escrib');
    await A.p.waitForFunction(() => document.getElementById('chat-escribiendo').textContent.includes('escribiendo'), null, { timeout: 5000 }).catch(() => {});
    const aparece = Date.now() - t0;
    const t1 = Date.now();
    await A.p.waitForFunction(() => document.getElementById('chat-escribiendo').textContent === '', null, { timeout: 8000 }).catch(() => {});
    const desaparece = Date.now() - t1;
    log('RF17', '"escribiendo…" aparece en máx. 2 s', aparece <= 2500, `${aparece} ms`);
    log('RF17', 'Desaparece tras 3 s sin teclear', desaparece >= 1500 && desaparece <= 5500, `${desaparece} ms después de la última tecla (3 s + intervalo de polling)`);
    await Bt.p.type('#message-input', 'o');
    await sleep(800);
    await Bt.p.press('#message-input', 'Enter');
    await sleep(2500);
    log('RF17', 'Desaparece al enviar', (await A.p.textContent('#chat-escribiendo')) === '', 'indicador vacío tras el envío');
  }

  // ======================================================== RF16 Avisos del navegador
  {
    const { ctx, p } = await nuevo(br);
    await ctx.addInitScript(() => {
      window.__avisos = [];
      Object.defineProperty(document, 'hidden', { get: () => true });
      const Falsa = function (titulo, o) { this.titulo = titulo; this.body = o.body; window.__avisos.push(this); };
      Falsa.permission = 'granted';
      Falsa.requestPermission = () => Promise.resolve('granted');
      Falsa.prototype.close = function () {};
      window.Notification = Falsa;
    });
    await login(p, 'ana@troqly.test');
    await p.goto(B + 'perfil.php');
    await sleep(1500);
    await api(Bt.p, 'POST', '', { action: 'enviar_mensaje', usuario_id_destinatario: idAna, contenido: 'Aviso de prueba con un texto bastante largo para recortar' });
    await p.waitForFunction(() => window.__avisos.length > 0, null, { timeout: 8000 }).catch(() => {});
    const av = await p.evaluate(() => window.__avisos.map(a => ({ t: a.titulo, b: a.body })));
    log('RF16', 'Aviso con remitente y 40 caracteres', av.length === 1 && av[0].t === 'Beto Ramírez' && av[0].b.length <= 40, JSON.stringify(av[0] || {}));
    await Promise.all([p.waitForURL(/chat\.php/, { timeout: 5000 }).catch(() => {}), p.evaluate(() => window.__avisos[0].onclick())]);
    log('RF16', 'Clic en el aviso abre la conversación', p.url().includes('chat.php?usuario_id_destinatario=' + idBeto), p.url().replace(B, ''));
    await p.goto(B + 'perfil.php');
    await Promise.all([p.waitForLoadState('load'), p.click('[data-interruptor=avisos]')]);
    log('RF16', 'Interruptor guarda la preferencia', sql('SELECT notificaciones FROM usuarios WHERE id = ?', idAna)[0].notificaciones === 0, 'notificaciones=0');
    await p.evaluate(() => { window.__avisos = []; });
    await api(Bt.p, 'POST', '', { action: 'enviar_mensaje', usuario_id_destinatario: idAna, contenido: 'No debe avisar' });
    await sleep(6500);
    log('RF16', 'Silenciado no genera avisos', (await p.evaluate(() => window.__avisos.length)) === 0, '0 avisos con el interruptor apagado');
    await Promise.all([p.waitForLoadState('load'), p.click('[data-interruptor=avisos]')]);
    await ctx.close();
  }

  // ======================================================== RF10 / RF11 Trueques
  {
    // Ana (dueña de 1 y 2) quiere el 3 de Beto; ofrece el 1.
    await A.p.goto(B + 'proponer.php?producto=1');
    log('RF10', 'No se puede proponer sobre un artículo propio', A.p.url().endsWith('index.php') && /propio artículo/.test(await A.p.textContent('body')), 'redirigido con aviso');
    await A.p.goto(B + 'proponer.php?producto=3');
    const opciones = await A.p.$$eval('input[name=ofrecido]', i => i.map(x => Number(x.value)));
    log('RF10', 'Solo lista mis artículos disponibles', opciones.length >= 2 && opciones.every(v => sql('SELECT usuario_id FROM productos WHERE id = ?', v)[0].usuario_id === idAna), `opciones: ${opciones.join(', ')}`);
    await A.p.check('input[name=ofrecido][value="1"]');
    await Promise.all([A.p.waitForLoadState('load'), A.p.click('main form button[type=submit]')]);
    const i1 = sql("SELECT * FROM intercambios WHERE producto_solicitado_id = 3 AND producto_ofrecido_id = 1")[0];
    log('RF10', 'Se crea la propuesta pendiente', i1 && i1.estado === 'pendiente' && i1.proponente_id === idAna && i1.receptor_id === idBeto, `intercambio ${i1 && i1.id}: ${i1 && i1.estado}`);
    const aviso = sql("SELECT tipo, contenido FROM mensajes_chat WHERE intercambio_id = ? AND usuario_id_destinatario = ?", i1.id, idBeto)[0];
    log('RF10', 'Se avisa al dueño por el chat', aviso && aviso.tipo === 'propuesta', aviso ? aviso.contenido : 'sin mensaje');
    await A.p.goto(B + 'proponer.php?producto=3');
    log('RF10', 'No se repite una propuesta pendiente', /Ya tienes una propuesta pendiente/.test(await A.p.textContent('body')), 'aviso de propuesta existente');
    await A.p.goto(B + 'proponer.php?producto=4');
    const ops2 = await A.p.$$eval('input[name=ofrecido]', i => i.map(x => Number(x.value)));
    const forzado = await postForm(A.p, 'proponer.php', { producto: 4, ofrecido: 1 });
    log('RF10', 'Un artículo ofrecido no puede estar en dos propuestas pendientes', !ops2.includes(1) && /Elige uno de tus artículos/.test(forzado.html), 'el artículo 1 no aparece y el POST forzado se rechaza');
    const ajeno = await postForm(A.p, 'proponer.php', { producto: 4, ofrecido: 5 });
    log('RF10', 'No se puede ofrecer un artículo ajeno', /Elige uno de tus artículos/.test(ajeno.html), 'POST con artículo de otro usuario rechazado');

    // Carla también quiere el 3 (ofrece su 5); Diego quiere el 1 de Ana (ofrece su 7)
    const Cc = await nuevo(br); await login(Cc.p, 'carla@troqly.test', 'NuevaClave9');
    await postForm(Cc.p, 'proponer.php', { producto: 3, ofrecido: 5 });
    const Dd = await nuevo(br); await login(Dd.p, 'diego@troqly.test');
    await postForm(Dd.p, 'proponer.php', { producto: 1, ofrecido: 7 });
    const pend = sql("SELECT COUNT(*) n FROM intercambios WHERE estado = 'pendiente'")[0].n;

    await Bt.p.goto(B + 'propuestas.php');
    const badge = await Bt.p.$eval('header [data-badge=propuestas]', b => b.textContent);
    log('RF11', 'El dueño ve sus propuestas recibidas', (await Bt.p.$$('[data-intercambio][data-estado=pendiente]')).length === 2 && badge === '2', `2 pendientes; contador en la barra: ${badge}`);
    const forzar = await postForm(A.p, 'propuestas.php', { accion: 'aceptar', intercambio_id: i1.id });
    log('RF11', 'El proponente no puede aceptar su propia propuesta', sql('SELECT estado FROM intercambios WHERE id = ?', i1.id)[0].estado === 'pendiente' && /Solo quien recibe/.test(forzar.html), 'rechazado');
    Bt.p.once('dialog', d => d.accept());
    await Promise.all([Bt.p.waitForLoadState('load'), Bt.p.click(`[data-intercambio="${i1.id}"] button[value=aceptar]`)]);
    const est = sql('SELECT estado, fecha_respuesta FROM intercambios WHERE id = ?', i1.id)[0];
    const disp = sql('SELECT id, disponible FROM productos WHERE id IN (1, 3)');
    log('RF11', 'Aceptar: propuesta aceptada y ambos artículos no disponibles', est.estado === 'aceptado' && disp.every(d => d.disponible === 0), `estado=${est.estado}; disponibles: ${JSON.stringify(disp)}`);
    const otras = sql("SELECT producto_solicitado_id s, producto_ofrecido_id o, estado FROM intercambios WHERE id <> ? ORDER BY id", i1.id);
    log('RF11', 'Se cancelan las otras propuestas con esos artículos', otras.every(o => o.estado === 'cancelado'), JSON.stringify(otras));
    await A.p.goto(B + 'index.php');
    log('RF11', 'Los artículos intercambiados salen del listado', !(await A.p.$('article[data-producto="1"]')) && !(await A.p.$('article[data-producto="3"]')), 'artículos 1 y 3 ausentes');
    await A.p.goto(B + 'propuestas.php?vista=enviadas');
    log('RF11', 'El proponente ve el resultado', /Aceptada/.test(await A.p.textContent(`[data-intercambio="${i1.id}"]`)), 'estado "Aceptada" en Enviadas');
    const msj = sql("SELECT contenido FROM mensajes_chat WHERE intercambio_id = ? AND usuario_id_destinatario = ? AND tipo = 'sistema'", i1.id, idAna);
    log('RF11', 'Aviso por chat al proponente', msj.length === 1 && /Acepté tu propuesta/.test(msj[0].contenido), msj[0] && msj[0].contenido);
    const otra = await postForm(Bt.p, 'propuestas.php', { accion: 'aceptar', intercambio_id: i1.id });
    log('RF11', 'No se puede aceptar dos veces', /ya no está pendiente/.test(otra.html), 'segundo intento rechazado');
    await A.p.goto(B + 'perfil.php');
    log('RF05', 'Un artículo intercambiado no se puede reactivar', /Intercambiado/.test(await A.p.textContent('[data-mi-producto="1"]')) && !(await A.p.$('[data-mi-producto="1"] form')), 'sin botón de disponibilidad');

    // Rechazar y cancelar: Carla propone su 6 por el 4 de Beto; Beto rechaza. Carla propone su 6 por el 2 de Ana y cancela.
    await postForm(Cc.p, 'proponer.php', { producto: 4, ofrecido: 6 });
    const i2 = sql("SELECT id FROM intercambios WHERE producto_solicitado_id = 4 AND producto_ofrecido_id = 6 AND estado = 'pendiente'")[0].id;
    await postForm(Bt.p, 'propuestas.php', { accion: 'rechazar', intercambio_id: i2 });
    log('RF11', 'Rechazar', sql('SELECT estado FROM intercambios WHERE id = ?', i2)[0].estado === 'rechazado' && sql('SELECT disponible FROM productos WHERE id = 4')[0].disponible === 1, 'estado=rechazado; el artículo sigue disponible');
    await postForm(Cc.p, 'proponer.php', { producto: 2, ofrecido: 6 });
    const i3 = sql("SELECT id FROM intercambios WHERE producto_solicitado_id = 2 AND estado = 'pendiente'")[0].id;
    const ajenoCancel = await postForm(A.p, 'propuestas.php', { accion: 'cancelar', intercambio_id: i3 });
    await postForm(Cc.p, 'propuestas.php', { accion: 'cancelar', intercambio_id: i3 });
    log('RF11', 'Cancelar (solo quien la envió)', /Solo quien envió/.test(ajenoCancel.html) && sql('SELECT estado FROM intercambios WHERE id = ?', i3)[0].estado === 'cancelado', 'Ana no puede cancelar; Carla sí');
    // Concurrencia: dos propuestas sobre el 8 de Diego; se acepta una y la otra ya no se puede aceptar.
    await postForm(Cc.p, 'proponer.php', { producto: 8, ofrecido: 6 });
    await postForm(Bt.p, 'proponer.php', { producto: 8, ofrecido: 4 });
    const [x, y] = sql("SELECT id FROM intercambios WHERE producto_solicitado_id = 8 AND estado = 'pendiente' ORDER BY id").map(r => r.id);
    sql("UPDATE productos SET disponible = 0 WHERE id = 4"); // el artículo ofrecido en y deja de estar disponible por otra vía
    const ry = await postForm(Dd.p, 'propuestas.php', { accion: 'aceptar', intercambio_id: y });
    log('RF11', 'No se acepta si un artículo ya no está disponible', /ya no está disponible/.test(ry.html) && sql('SELECT estado FROM intercambios WHERE id = ?', y)[0].estado === 'pendiente' && sql('SELECT disponible FROM productos WHERE id = 8')[0].disponible === 1, 'transacción revertida; el artículo 8 sigue disponible');
    sql("UPDATE productos SET disponible = 1 WHERE id = 4");
    await Cc.ctx.close(); await Dd.ctx.close();
  }

  // ======================================================== RF12 Reportes
  {
    await A.p.goto(B + 'reportar.php?producto=2');
    log('RF12', 'No se puede reportar lo propio', A.p.url().endsWith('index.php'), 'redirigido');
    await A.p.goto(B + 'reportar.php?producto=11');
    await A.p.selectOption('#motivo', 'Fraude o engaño'); await A.p.fill('#detalle', 'Parece una foto de internet');
    await Promise.all([A.p.waitForLoadState('load'), A.p.click('main form button[type=submit]')]);
    const rep = sql('SELECT * FROM reportes WHERE producto_id = 11');
    log('RF12', 'Reporte con motivo', rep.length === 1 && rep[0].motivo === 'Fraude o engaño' && rep[0].estado === 'pendiente', JSON.stringify({ motivo: rep[0].motivo, estado: rep[0].estado }));
    await A.p.goto(B + 'reportar.php?producto=11');
    const dup = await postForm(A.p, 'reportar.php', { producto: 11, motivo: 'Otro', detalle: '' });
    log('RF12', 'No se puede reportar dos veces', !!(await A.p.$('[data-ya-reportado]')) && sql('SELECT COUNT(*) n FROM reportes WHERE producto_id = 11')[0].n === 1, 'aviso "Ya reportaste" y un solo registro');
    const malo = await postForm(Bt.p, 'reportar.php', { producto: 11, motivo: 'Inventado', detalle: '' });
    log('RF12', 'Motivo fuera de la lista rechazado', /Elige un motivo/.test(malo.html), 'rechazado');
  }

  // ======================================================== RF21 Chat: leyenda "artículo en revisión"
  {
    const idIris = id('iris@troqly.test'), idJorge = id('jorge@troqly.test');
    const ahoraSql = new Date(Date.now() - 3600e3).toISOString().slice(0, 19).replace('T', ' ');
    sql("INSERT INTO productos (usuario_id, titulo, descripcion, imagen_url, categoria, disponible, oculto, estado_publicacion, aprobado_por_id, aprobado_por_nombre, fecha_aprobacion, fecha_publicacion) VALUES (?, 'Mochila de viaje', '', 'assets/img/demo/balon.svg', 'Otros', 1, 0, 'aprobado', 1, 'Administración Troqly', ?, ?)", idIris, ahoraSql, ahoraSql);
    sql("INSERT INTO productos (usuario_id, titulo, descripcion, imagen_url, categoria, disponible, oculto, estado_publicacion, aprobado_por_id, aprobado_por_nombre, fecha_aprobacion, fecha_publicacion) VALUES (?, 'Patineta clásica', '', 'assets/img/demo/balon.svg', 'Otros', 1, 0, 'aprobado', 1, 'Administración Troqly', ?, ?)", idJorge, ahoraSql, ahoraSql);
    const mochila = sql("SELECT id FROM productos WHERE titulo = 'Mochila de viaje'")[0].id;
    const patineta = sql("SELECT id FROM productos WHERE titulo = 'Patineta clásica'")[0].id;
    const Jo = await nuevo(br); await login(Jo.p, 'jorge@troqly.test');
    const Ir = await nuevo(br); await login(Ir.p, 'iris@troqly.test');
    await Jo.p.goto(B + 'proponer.php?producto=' + mochila);
    await postForm(Jo.p, 'proponer.php', { producto: mochila, ofrecido: patineta });
    const inter = sql('SELECT id FROM intercambios WHERE producto_solicitado_id = ? AND producto_ofrecido_id = ?', mochila, patineta)[0].id;
    await Jo.p.goto(B + 'publicar.php?id=' + patineta);
    await Jo.p.fill('#descripcion', 'Ruedas nuevas');
    await Promise.all([Jo.p.waitForLoadState('load'), Jo.p.click('main form button[type=submit]')]);
    await Ir.p.goto(B + 'chat.php?usuario_id_destinatario=' + idJorge); await sleep(1500);
    const leyenda = (await Ir.p.isVisible('#chat-revision')) ? await Ir.p.textContent('#chat-revision') : '';
    log('RF21', 'El chat muestra la leyenda "Artículo «…» en revisión"', /Artículo «Patineta clásica» en revisión/.test(leyenda), `"${leyenda.trim()}"`);
    await Ir.p.screenshot({ path: OUT + '/chat_en_revision.png' });
    const acep = await postForm(Ir.p, 'propuestas.php', { accion: 'aceptar', intercambio_id: inter });
    log('RF21', 'No se acepta un trueque con un artículo en revisión', /en revisión/.test(acep.html) && sql('SELECT estado FROM intercambios WHERE id = ?', inter)[0].estado === 'pendiente' && sql('SELECT disponible FROM productos WHERE id = ?', mochila)[0].disponible === 1, 'propuesta sigue pendiente y la mochila disponible');
    await Adm.p.goto(B + 'admin/index.php?vista=aprobaciones');
    await Promise.all([Adm.p.waitForLoadState('load'), Adm.p.click(`tr[data-aprobacion="${patineta}"] button[value=aprobar]`)]);
    await sleep(3500);
    log('RF21', 'Al aprobarlo la leyenda desaparece sola', !(await Ir.p.isVisible('#chat-revision')), 'la leyenda se oculta en la siguiente consulta del chat');
    await Jo.ctx.close(); await Ir.ctx.close();
  }

  // ======================================================== RF13 Moderación
  {
    await A.p.goto(B + 'admin/index.php');
    log('RF13', 'Usuario normal no entra al panel', /Acceso denegado/.test(await A.p.textContent('body')), 'HTTP 403 "Acceso denegado"');
    const Ad = await nuevo(br); await login(Ad.p, 'admin@troqly.test');
    await Ad.p.goto(B + 'admin/index.php?vista=reportes');
    log('RF13', 'El administrador ve los reportes', (await Ad.p.$$('tr[data-reporte]')).length === 1, '1 reporte en la tabla');
    await Ad.p.screenshot({ path: OUT + '/admin_reportes.png', fullPage: true });
    await Promise.all([Ad.p.waitForLoadState('load'), Ad.p.click('tr[data-reporte] button[value=ocultar]')]);
    await A.p.goto(B + 'index.php');
    log('RF13', 'Ocultar: la publicación sale del listado y el reporte se resuelve', sql('SELECT oculto FROM productos WHERE id = 11')[0].oculto === 1 && !(await A.p.$('article[data-producto="11"]')) && sql('SELECT estado FROM reportes WHERE producto_id = 11')[0].estado === 'resuelto', 'oculto=1; estado=resuelto');
    const idFer = id('fernando@troqly.test');
    const Fe = await nuevo(br); await login(Fe.p, 'fernando@troqly.test');
    await Ad.p.goto(B + 'admin/index.php?vista=usuarios');
    Ad.p.once('dialog', d => d.accept());
    await Promise.all([Ad.p.waitForLoadState('load'), Ad.p.click(`tr[data-admin-usuario="${idFer}"] button[value=suspender]`)]);
    await Fe.p.goto(B + 'perfil.php');
    log('RF13', 'Una cuenta suspendida pierde la sesión abierta', Fe.p.url().includes('login.php') && /suspendida/.test(await Fe.p.textContent('body')), 'expulsada en la siguiente petición');
    await login(Fe.p, 'fernando@troqly.test');
    log('RF13', 'Una cuenta suspendida no inicia sesión', /suspendida/.test(await Fe.p.textContent('.alerta-error')), 'mensaje "Tu cuenta está suspendida"');
    await A.p.goto(B + 'index.php?q=desarmadores');
    log('RF13', 'Publicaciones de cuentas suspendidas no se muestran', !!(await A.p.$('[data-sin-resultados]')), 'el juego de desarmadores de Fernando ya no aparece');
    const mod = await postForm(A.p, 'admin/index.php', { accion: 'reactivar', id: idFer });
    log('RF13', 'Un usuario normal no puede ejecutar acciones de moderación', mod.status === 403 && sql('SELECT activo FROM usuarios WHERE id = ?', idFer)[0].activo === 0, `HTTP ${mod.status}`);
    await Ad.p.goto(B + 'admin/index.php?vista=publicaciones');
    Ad.p.once('dialog', d => d.accept());
    await Promise.all([Ad.p.waitForLoadState('load'), Ad.p.click('tr[data-admin-producto="15"] button[value=eliminar]')]);
    log('RF13', 'Eliminar una publicación sin trueques', sql('SELECT COUNT(*) n FROM productos WHERE id = 15')[0].n === 0, 'artículo 15 eliminado');
    Ad.p.once('dialog', d => d.accept());
    await Promise.all([Ad.p.waitForLoadState('load'), Ad.p.click('tr[data-admin-producto="1"] button[value=eliminar]')]);
    log('RF13', 'No se elimina una publicación con trueques (se sugiere ocultar)', sql('SELECT COUNT(*) n FROM productos WHERE id = 1')[0].n === 1 && /ocúltala/.test(await Ad.p.textContent('body')), 'protegida por integridad');
    await Ad.p.goto(B + 'admin/index.php?vista=seguridad');
    const filas = (await Ad.p.$$('tbody tr')).length;
    log('RF13', 'El administrador consulta el registro de seguridad', filas > 10, `${filas} eventos visibles`);
    await Ad.ctx.close(); await Fe.ctx.close();
  }

  // ======================================================== RF22 Eliminar la cuenta
  {
    const { ctx, p } = await nuevo(br);
    await p.goto(B + 'registro.php');
    await postForm(p, 'registro.php', { nombre: 'Cuenta Para Borrar', email: 'borrar@troqly.test', telefono: '4429998877', password: 'Borrar123', confirmar: 'Borrar123', terminos: '1' });
    const idB = id('borrar@troqly.test'), idA = id('ana@troqly.test');
    const f = new Date().toISOString().slice(0, 19).replace('T', ' ');
    sql("INSERT INTO productos (usuario_id, titulo, descripcion, imagen_url, categoria, disponible, oculto, estado_publicacion, fecha_publicacion) VALUES (?, 'Artículo de la cuenta a borrar', '', 'assets/img/demo/balon.svg', 'Otros', 1, 0, 'aprobado', ?)", idB, f);
    const prodB = sql("SELECT id FROM productos WHERE usuario_id = ?", idB)[0].id;
    const prodA = sql("SELECT id FROM productos WHERE usuario_id = ? ORDER BY id LIMIT 1", idA)[0].id;
    sql("INSERT INTO intercambios (producto_solicitado_id, producto_ofrecido_id, proponente_id, receptor_id, estado, fecha) VALUES (?, ?, ?, ?, 'pendiente', ?)", prodA, prodB, idB, idA, f);
    sql("INSERT INTO mensajes_chat (usuario_id_remitente, usuario_id_destinatario, tipo, contenido, fecha_envio) VALUES (?, ?, 'texto', 'hola desde la cuenta a borrar', ?)", idB, idA, f);
    sql("INSERT INTO reportes (producto_id, reportante_id, motivo, fecha) VALUES (?, ?, 'Spam o publicación repetida', ?)", prodA, idB, f);
    await login(p, 'borrar@troqly.test', 'Borrar123');
    await p.goto(B + 'perfil.php');
    const seccion = await p.isVisible('#eliminar');
    const mal = await postForm(p, 'perfil.php', { accion: 'eliminar_cuenta', password: 'Incorrecta1', confirmo: '1' });
    const sinCasilla = await postForm(p, 'perfil.php', { accion: 'eliminar_cuenta', password: 'Borrar123' });
    log('RF22', 'Eliminar la cuenta pide contraseña y confirmación', seccion && /contraseña no es correcta/.test(mal.html) && /Marca la casilla/.test(sinCasilla.html) && sql('SELECT COUNT(*) n FROM usuarios WHERE id = ?', idB)[0].n === 1, 'contraseña incorrecta o sin casilla: la cuenta sigue');
    await p.fill('#password_eliminar', 'Borrar123');
    await p.check('#eliminar input[name=confirmo]');
    p.once('dialog', d => d.accept());
    await Promise.all([p.waitForLoadState('load'), p.click('#eliminar button[type=submit]')]);
    const aviso = await p.textContent('.alerta-exito').catch(() => '');
    const quedan = sql(`SELECT (SELECT COUNT(*) FROM usuarios WHERE id = ${idB}) u, (SELECT COUNT(*) FROM productos WHERE usuario_id = ${idB}) pr,
      (SELECT COUNT(*) FROM mensajes_chat WHERE usuario_id_remitente = ${idB} OR usuario_id_destinatario = ${idB}) m,
      (SELECT COUNT(*) FROM intercambios WHERE proponente_id = ${idB} OR receptor_id = ${idB}) i, (SELECT COUNT(*) FROM reportes WHERE reportante_id = ${idB}) r`)[0];
    log('RF22', 'Se borran la cuenta y todos sus datos', /Eliminamos tu cuenta/.test(aviso) && p.url().endsWith('index.php') && quedan.u + quedan.pr + quedan.m + quedan.i + quedan.r === 0 && sql('SELECT COUNT(*) n FROM productos WHERE id = ?', prodA)[0].n === 1, `cuenta, artículos, mensajes, propuestas y reportes: ${JSON.stringify(quedan)}; los artículos de Ana siguen`);
    await login(p, 'borrar@troqly.test', 'Borrar123');
    log('RF22', 'La cuenta eliminada ya no puede entrar', p.url().includes('login.php'), 'login rechazado');
    log('RNF10', 'Eliminación registrada en el log de seguridad', /"evento":"cuenta_eliminada"/.test(logSeg()), 'evento cuenta_eliminada');
    await ctx.close();
    await Adm.p.goto(B + 'perfil.php');
    const admSec = await Adm.p.isVisible('#eliminar');
    const admPost = await postForm(Adm.p, 'perfil.php', { accion: 'eliminar_cuenta', password: 'Troqly2026', confirmo: '1' });
    log('RF22', 'Un administrador no puede eliminarse desde la web', !admSec && /administrador no se eliminan/.test(admPost.html) && sql("SELECT COUNT(*) n FROM usuarios WHERE email = 'admin@troqly.test'")[0].n === 1, 'sección oculta y POST rechazado');
  }

  // ======================================================== RNF12 Filtro de entrada (middleware) e inyección SQL
  {
    const { ctx, p } = await nuevo(br);
    await p.goto(B + 'login.php');
    const antes = logAtaques().length;
    const fallosAntes = sql("SELECT intentos_fallidos FROM usuarios WHERE email = 'carla@troqly.test'")[0].intentos_fallidos;
    const intentos = [
      ['login.php', { email: "carla@troqly.test' OR '1'='1", password: 'x' }, 'SQLi', 'email'],
      ['login.php', { email: "admin@troqly.test'-- ", password: 'x' }, 'SQLi', 'email'],
      ['recuperar.php', { email: "x' UNION SELECT password FROM usuarios -- " }, 'SQLi', 'email'],
    ];
    let todos = true, det = [];
    for (const [url, datos, tipo, campo] of intentos) {
      const r = await postForm(p, url, datos);
      const ok = r.status === 400 && /No pudimos procesar tu solicitud/.test(r.html) && !/SQL|PDO|syntax|usuarios/i.test(r.html);
      todos = todos && ok; det.push(`${url}:${r.status}`);
    }
    log('RNF12', 'Inyección SQL en formularios: detenida con error genérico', todos && sql("SELECT intentos_fallidos FROM usuarios WHERE email = 'carla@troqly.test'")[0].intentos_fallidos === fallosAntes, det.join(', ') + '; la base no se tocó');
    const gets = [
      ['index.php?q=' + encodeURIComponent("1' UNION SELECT email, password FROM usuarios -- "), 'SQLi'],
      ['index.php?categoria=' + encodeURIComponent("Hogar' AND SLEEP(5)-- "), 'SQLi'],
      ['index.php?q=' + encodeURIComponent('%3Cscript%3Ealert(1)%3C%2Fscript%3E'), 'XSS/HTML'],
      ['index.php?q=' + encodeURIComponent('&lt;iframe src=x&gt;'), 'XSS/HTML'],
      ['index.php?q=' + encodeURIComponent('<svg/onload=alert(1)>'), 'XSS/HTML'],
      ['index.php?q=' + encodeURIComponent('javascript:alert(1)'), 'XSS/HTML'],
      ['index.php?q=' + encodeURIComponent('＜script＞alert(1)＜/script＞'), 'XSS/HTML'],
      ['index.php?q=' + encodeURIComponent('<scr\u0000ipt>alert(1)</script>'), 'XSS/HTML'],
      ['index.php?' + encodeURIComponent('<script>') + '=1', 'XSS/HTML'],
    ];
    const bloqueados = [];
    for (const [url, tipo] of gets) { const r = await p.goto(B + url); if (r.status() === 400) bloqueados.push(tipo); }
    log('RNF12', 'Variantes codificadas, mayúsculas, ancho completo y byte nulo bloqueadas', bloqueados.length === gets.length, `${bloqueados.length}/${gets.length} bloqueadas (doble URL-encoding, entidades HTML, <svg onload>, javascript:, ＜script＞, \\0, nombre de campo)`);
    const nuevas = logAtaques().slice(antes).trim().split('\n');
    const formato = /^\[\d{4}-\d\d-\d\d \d\d:\d\d:\d\d\.\d{3} [+-]\d\d:\d\d\] IP=127\.0\.0\.1 \| (GET|POST) \/[\w\/.]+ \| Motivo: (SQLi|XSS\/HTML) - [^|]+ \| Campo: [^|]+ \| Usuario: [-\d]+ \| Fragmento: ".*"$/;
    log('RNF12', 'Cada intento en security.log con fecha y hora exacta, IP, ruta y motivo', nuevas.length === intentos.length + gets.length && nuevas.every(l => formato.test(l)), `${nuevas.length} líneas; ej.: ${nuevas[0].slice(0, 150)}`);
    log('RNF12', 'security.log es un archivo dedicado (no se mezcla con seguridad.log)', !/UNION SELECT/.test(logSeg()) && /UNION SELECT/.test(logAtaques()), 'logs/security.log separado de logs/seguridad.log');
    const legit = ["O'Reilly", 'Rock & roll', '50% de descuento', 'Te doy <3 por él', 'libro "nuevo"', 'drop de agua', 'select de fútbol', 'and 1 más'];
    const pasan = [];
    for (const q of legit) { const r = await p.goto(B + 'index.php?q=' + encodeURIComponent(q)); if (r.status() === 200) pasan.push(q); }
    log('RNF12', 'Texto normal no se bloquea (sin falsos positivos)', pasan.length === legit.length, `${pasan.length}/${legit.length}: ${legit.join(' · ')}`);
    const hta = fs.readFileSync(V2 + '/logs/.htaccess', 'utf8');
    log('RNF12', 'security.log no es accesible desde el navegador', /Require all denied/.test(hta), 'logs/.htaccess: "Require all denied" (Apache/XAMPP responde 403)');
    await ctx.close();
    // Revisión estática: 100 % sentencias preparadas
    const archivos = execFileSync('find', [V2, '-name', '*.php', '-not', '-path', '*/_respaldo*', '-not', '-path', '*/vendor/*']).toString().trim().split('\n');
    const hallazgos = [];
    for (const f of archivos) {
      fs.readFileSync(f, 'utf8').split('\n').forEach((l, i) => {
        const rel = path.relative(V2, f) + ':' + (i + 1);
        if (/->(query|exec)\s*\(/.test(l) && !/PRAGMA (foreign_keys|busy_timeout)/.test(l)) hallazgos.push(rel + ' query/exec');
        if (/LIMIT\s*"\s*\.|OFFSET\s*'\s*\./.test(l)) hallazgos.push(rel + ' LIMIT concatenado');
        if (/prepare\([^)]*\$_(GET|POST|REQUEST|COOKIE)/.test(l)) hallazgos.push(rel + ' entrada en SQL');
      });
    }
    log('RNF12', '100 % de consultas con sentencias preparadas', hallazgos.length === 0, hallazgos.length ? hallazgos.join('; ') : `${archivos.length} archivos PHP revisados: sin query()/exec() con datos, LIMIT enlazado`);
  }

  // ======================================================== RNF transversales
  {
    const s = logSeg();
    const eventos = ['login_ok', 'login_fallido', 'cuenta_bloqueada', 'recuperacion_solicitada', 'password_cambiado', '2fa_activado', '2fa_desactivado', 'entrada_rechazada', 'csrf_rechazado', 'moderacion_suspender'];
    const faltan = eventos.filter(e => !s.includes('"evento":"' + e + '"'));
    log('RNF10', 'Eventos de seguridad registrados', faltan.length === 0, faltan.length ? 'faltan: ' + faltan.join(', ') : eventos.join(', '));
    log('RNF10', 'El log no guarda contraseñas', !/Troqly2026|NuevaClave9|Segura123/.test(s), 'ninguna contraseña de prueba en el log');
    let ultimo = 0;
    for (let i = 0; i < 22; i++) { const r = await api(A.p, 'POST', '', { action: 'enviar_mensaje', usuario_id_destinatario: idBeto, contenido: 'rafaga ' + i }); ultimo = r.status; }
    log('RNF11', 'Límite de 20 mensajes por minuto', ultimo === 429, `mensaje 22 → HTTP ${ultimo}`);
    const paginas = ['index.php', 'login.php', 'registro.php', 'recuperar.php', 'terminos.php', 'privacidad.php'];
    const { ctx, p } = await nuevo(br, { viewport: { width: 375, height: 800 } });
    let sinViewport = [], scroll = [];
    for (const pg of paginas) {
      await p.goto(B + pg);
      if (!(await p.$('meta[name=viewport]'))) sinViewport.push(pg);
      const w = await p.evaluate(() => document.documentElement.scrollWidth);
      if (w > 375) scroll.push(pg + '=' + w);
    }
    await login(p, 'beto@troqly.test');
    for (const pg of ['perfil.php', 'publicar.php', 'propuestas.php', 'chat.php', 'seguridad_2fa.php']) {
      await p.goto(B + pg);
      if (!(await p.$('meta[name=viewport]'))) sinViewport.push(pg);
      const w = await p.evaluate(() => document.documentElement.scrollWidth);
      if (w > 375) scroll.push(pg + '=' + w);
    }
    log('RNF05', 'Todas las páginas con viewport', sinViewport.length === 0, sinViewport.join(', ') || '11 de 11');
    log('RNF05', 'Sin desplazamiento horizontal a 375 px', scroll.length === 0, scroll.join(', ') || 'ninguna página se desborda');
    await p.goto(B + 'index.php');
    const m0 = await p.$eval('#menuMovil', m => getComputedStyle(m).display);
    await p.click('#menuToggle');
    const m1 = await p.$eval('#menuMovil', m => getComputedStyle(m).display);
    const logo = await p.$eval('header img', i => i.naturalWidth > 0);
    log('RNF05', 'Menú móvil se abre y cierra; logo visible', m0 === 'none' && m1 !== 'none' && logo, `cerrado=${m0}, abierto=${m1}, logo cargado=${logo}`);
    await p.screenshot({ path: OUT + '/movil_inicio.png' });
    await p.goto(B + 'chat.php?usuario_id_destinatario=' + idAna);
    await p.waitForSelector('#chat-activo:not(.hidden)');
    await sleep(800);
    const lista = await p.$eval('#chat-sidebar', s => getComputedStyle(s).display);
    log('RNF05', 'Chat en el teléfono: una columna', lista === 'none' && await p.isVisible('#message-input'), 'al abrir la conversación se oculta la lista');
    await p.screenshot({ path: OUT + '/movil_chat.png' });
    await ctx.close();
    const t0 = Date.now(); await A.p.goto(B + 'index.php'); const carga = Date.now() - t0;
    log('RNF04', 'Carga de la página de inicio', carga < 3000, `${carga} ms (servidor local)`);
    const err = fs.existsSync(V2 + '/logs/errores.log') ? fs.readFileSync(V2 + '/logs/errores.log', 'utf8') : '';
    log('Calidad', 'Sin errores internos durante las pruebas', err.trim() === '', err.trim() ? err.trim().split('\n').slice(-3).join(' | ') : 'logs/errores.log vacío');
    const php = fs.readFileSync(__dirname + '/php.log', 'utf8');
    const avisos = php.split('\n').filter(l => /PHP (Warning|Notice|Deprecated|Fatal)/.test(l));
    log('Calidad', 'Sin advertencias de PHP', avisos.length === 0, avisos.length ? avisos.slice(0, 3).join(' | ') : 'ninguna');
  }

  await br.close();
  fs.writeFileSync(OUT + '/resultados.json', JSON.stringify(R, null, 1));
  const total = R.length, fallas = R.filter(r => r.resultado === 'FALLA').length;
  console.log(`\nTOTAL ${total} · PASA ${total - fallas} · FALLA ${fallas}`);
})().catch(e => { console.error(e); fs.writeFileSync(OUT + '/resultados.json', JSON.stringify(R, null, 1)); process.exit(1); });
