/*
 * Troqly - generador de códigos QR (modo byte, corrección de errores M, versiones 1 a 10).
 * Implementación propia basada en la norma ISO/IEC 18004, sin dependencias.
 * Uso: cualquier elemento con data-otpauth="texto" recibe un SVG con el código.
 */
(function () {
  'use strict';

  var ECC_POR_BLOQUE_M = [-1, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26];
  var BLOQUES_M = [-1, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5];
  var BITS_FORMATO_M = 0; // L=1, M=0, Q=3, H=2

  function modulosDatos(ver) {
    var r = (16 * ver + 128) * ver + 64;
    if (ver >= 2) {
      var n = Math.floor(ver / 7) + 2;
      r -= (25 * n - 10) * n - 55;
      if (ver >= 7) r -= 36;
    }
    return r;
  }

  function codewordsDatos(ver) {
    return Math.floor(modulosDatos(ver) / 8) - ECC_POR_BLOQUE_M[ver] * BLOQUES_M[ver];
  }

  function gfMul(x, y) {
    var z = 0;
    for (var i = 7; i >= 0; i--) {
      z = (z << 1) ^ ((z >>> 7) * 0x11d);
      z ^= ((y >>> i) & 1) * x;
    }
    return z & 0xff;
  }

  function divisorRS(grado) {
    var r = [];
    for (var i = 0; i < grado - 1; i++) r.push(0);
    r.push(1);
    var raiz = 1;
    for (i = 0; i < grado; i++) {
      for (var j = 0; j < r.length; j++) {
        r[j] = gfMul(r[j], raiz);
        if (j + 1 < r.length) r[j] ^= r[j + 1];
      }
      raiz = gfMul(raiz, 0x02);
    }
    return r;
  }

  function restoRS(datos, divisor) {
    var r = divisor.map(function () { return 0; });
    datos.forEach(function (b) {
      var factor = b ^ r.shift();
      r.push(0);
      divisor.forEach(function (coef, i) { r[i] ^= gfMul(coef, factor); });
    });
    return r;
  }

  function utf8(texto) {
    var bytes = [];
    var e = unescape(encodeURIComponent(texto));
    for (var i = 0; i < e.length; i++) bytes.push(e.charCodeAt(i));
    return bytes;
  }

  function crear(texto) {
    var datos = utf8(texto);
    var ver;
    for (ver = 1; ver <= 10; ver++) {
      var bitsConteo = ver <= 9 ? 8 : 16;
      if (4 + bitsConteo + datos.length * 8 <= codewordsDatos(ver) * 8) break;
    }
    if (ver > 10) throw new Error('Texto demasiado largo para el código QR');
    var bitsConteo2 = ver <= 9 ? 8 : 16;

    // Flujo de bits
    var bits = [];
    function agregar(valor, n) { for (var i = n - 1; i >= 0; i--) bits.push((valor >>> i) & 1); }
    agregar(4, 4);
    agregar(datos.length, bitsConteo2);
    datos.forEach(function (b) { agregar(b, 8); });
    var capacidad = codewordsDatos(ver) * 8;
    agregar(0, Math.min(4, capacidad - bits.length));
    agregar(0, (8 - bits.length % 8) % 8);
    for (var relleno = 0xec; bits.length < capacidad; relleno ^= 0xec ^ 0x11) agregar(relleno, 8);
    var cw = [];
    for (var i = 0; i < bits.length; i += 8) {
      var b = 0;
      for (var k = 0; k < 8; k++) b = (b << 1) | bits[i + k];
      cw.push(b);
    }

    // Corrección de errores e intercalado
    var nBloques = BLOQUES_M[ver], eccLen = ECC_POR_BLOQUE_M[ver];
    var totales = Math.floor(modulosDatos(ver) / 8);
    var nCortos = nBloques - totales % nBloques;
    var largoCorto = Math.floor(totales / nBloques);
    var bloques = [], div = divisorRS(eccLen);
    for (i = 0, k = 0; i < nBloques; i++) {
      var dat = cw.slice(k, k + largoCorto - eccLen + (i < nCortos ? 0 : 1));
      k += dat.length;
      var ecc = restoRS(dat, div);
      if (i < nCortos) dat.push(0);
      bloques.push(dat.concat(ecc));
    }
    var final = [];
    for (i = 0; i < bloques[0].length; i++) {
      for (var j = 0; j < bloques.length; j++) {
        if (i !== largoCorto - eccLen || j >= nCortos) final.push(bloques[j][i]);
      }
    }

    // Matriz
    var tam = ver * 4 + 17;
    var m = [], fn = [];
    for (i = 0; i < tam; i++) { m.push(new Array(tam).fill(false)); fn.push(new Array(tam).fill(false)); }
    function fijar(x, y, v) { m[y][x] = v; fn[y][x] = true; }

    for (i = 0; i < tam; i++) { fijar(6, i, i % 2 === 0); fijar(i, 6, i % 2 === 0); }
    function buscador(x, y) {
      for (var dy = -4; dy <= 4; dy++) for (var dx = -4; dx <= 4; dx++) {
        var d = Math.max(Math.abs(dx), Math.abs(dy)), xx = x + dx, yy = y + dy;
        if (xx >= 0 && xx < tam && yy >= 0 && yy < tam) fijar(xx, yy, d !== 2 && d !== 4);
      }
    }
    buscador(3, 3); buscador(tam - 4, 3); buscador(3, tam - 4);

    var pos = [];
    if (ver > 1) {
      var nAl = Math.floor(ver / 7) + 2;
      var paso = Math.ceil((ver * 4 + 4) / (nAl * 2 - 2)) * 2;
      pos = [6];
      for (var p = tam - 7; pos.length < nAl; p -= paso) pos.splice(1, 0, p);
    }
    for (i = 0; i < pos.length; i++) for (j = 0; j < pos.length; j++) {
      if ((i === 0 && j === 0) || (i === 0 && j === pos.length - 1) || (i === pos.length - 1 && j === 0)) continue;
      for (var dy2 = -2; dy2 <= 2; dy2++) for (var dx2 = -2; dx2 <= 2; dx2++) {
        fijar(pos[i] + dx2, pos[j] + dy2, Math.max(Math.abs(dx2), Math.abs(dy2)) !== 1);
      }
    }

    function formato(mascara) {
      var d = (BITS_FORMATO_M << 3) | mascara, r = d;
      for (var i = 0; i < 10; i++) r = (r << 1) ^ ((r >>> 9) * 0x537);
      var bitsF = ((d << 10) | r) ^ 0x5412;
      function bit(i) { return ((bitsF >>> i) & 1) !== 0; }
      for (i = 0; i <= 5; i++) fijar(8, i, bit(i));
      fijar(8, 7, bit(6)); fijar(8, 8, bit(7)); fijar(7, 8, bit(8));
      for (i = 9; i < 15; i++) fijar(14 - i, 8, bit(i));
      for (i = 0; i < 8; i++) fijar(tam - 1 - i, 8, bit(i));
      for (i = 8; i < 15; i++) fijar(8, tam - 15 + i, bit(i));
      fijar(8, tam - 8, true);
    }
    formato(0);

    if (ver >= 7) {
      var r = ver;
      for (i = 0; i < 12; i++) r = (r << 1) ^ ((r >>> 11) * 0x1f25);
      var bitsV = (ver << 12) | r;
      for (i = 0; i < 18; i++) {
        var bv = ((bitsV >>> i) & 1) !== 0, a = tam - 11 + i % 3, bb = Math.floor(i / 3);
        fijar(a, bb, bv); fijar(bb, a, bv);
      }
    }

    // Colocar datos
    var idx = 0;
    for (var der = tam - 1; der >= 1; der -= 2) {
      if (der === 6) der = 5;
      for (var v = 0; v < tam; v++) for (j = 0; j < 2; j++) {
        var x = der - j, subir = ((der + 1) & 2) === 0, y = subir ? tam - 1 - v : v;
        if (!fn[y][x] && idx < final.length * 8) {
          m[y][x] = ((final[idx >>> 3] >>> (7 - (idx & 7))) & 1) !== 0;
          idx++;
        }
      }
    }

    function aplicar(mk) {
      for (var y = 0; y < tam; y++) for (var x = 0; x < tam; x++) {
        var inv;
        switch (mk) {
          case 0: inv = (x + y) % 2 === 0; break;
          case 1: inv = y % 2 === 0; break;
          case 2: inv = x % 3 === 0; break;
          case 3: inv = (x + y) % 3 === 0; break;
          case 4: inv = (Math.floor(x / 3) + Math.floor(y / 2)) % 2 === 0; break;
          case 5: inv = x * y % 2 + x * y % 3 === 0; break;
          case 6: inv = (x * y % 2 + x * y % 3) % 2 === 0; break;
          default: inv = ((x + y) % 2 + x * y % 3) % 2 === 0;
        }
        if (inv && !fn[y][x]) m[y][x] = !m[y][x];
      }
    }

    function penalizacion() {
      var total = 0, y, x, oscuros = 0;
      for (y = 0; y < tam; y++) {
        var corrida = 1;
        for (x = 1; x < tam; x++) {
          if (m[y][x] === m[y][x - 1]) { corrida++; if (corrida === 5) total += 3; else if (corrida > 5) total++; }
          else corrida = 1;
        }
      }
      for (x = 0; x < tam; x++) {
        var c2 = 1;
        for (y = 1; y < tam; y++) {
          if (m[y][x] === m[y - 1][x]) { c2++; if (c2 === 5) total += 3; else if (c2 > 5) total++; }
          else c2 = 1;
        }
      }
      for (y = 0; y < tam - 1; y++) for (x = 0; x < tam - 1; x++) {
        var c = m[y][x];
        if (c === m[y][x + 1] && c === m[y + 1][x] && c === m[y + 1][x + 1]) total += 3;
      }
      for (y = 0; y < tam; y++) for (x = 0; x < tam; x++) if (m[y][x]) oscuros++;
      var t = tam * tam;
      total += Math.floor(Math.abs(oscuros * 20 - t * 10) / t) * 10;
      return total;
    }

    var mejor = 0, minimo = Infinity;
    for (var mk = 0; mk < 8; mk++) {
      aplicar(mk); formato(mk);
      var pz = penalizacion();
      if (pz < minimo) { minimo = pz; mejor = mk; }
      aplicar(mk);
    }
    aplicar(mejor); formato(mejor);
    return m;
  }

  function svg(matriz, margen) {
    var tam = matriz.length, total = tam + margen * 2, ruta = '';
    for (var y = 0; y < tam; y++) for (var x = 0; x < tam; x++) {
      if (matriz[y][x]) ruta += 'M' + (x + margen) + ',' + (y + margen) + 'h1v1h-1z';
    }
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' + total + ' ' + total + '" shape-rendering="crispEdges" role="img">'
      + '<rect width="100%" height="100%" fill="#ffffff"/><path d="' + ruta + '" fill="#000000"/></svg>';
  }

  window.TroqlyQR = { crear: crear, svg: svg };

  document.querySelectorAll('[data-otpauth]').forEach(function (el) {
    try {
      el.innerHTML = svg(crear(el.getAttribute('data-otpauth')), 4);
    } catch (err) {
      el.textContent = 'No se pudo generar el código QR; usa la clave escrita.';
    }
  });
})();
