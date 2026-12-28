/* O ensaio das montagens no editor: o motor dos estilos (public/modelos/montagem-motor.js), o mesmo que faz o vídeo final, a
   correr ao vivo. Aqui só se trata do relógio, da música e dos vídeos, que passam por um <canvas> para poderem aparecer em
   vários sítios ao mesmo tempo. */
(function () {
  'use strict';
  var FPS = 30, LADO = 1600; // as fotos grandes são encolhidas para este lado, senão o ensaio engasga
  function mod(a, b) { return ((a % b) + b) % b; }

  function palco(caixa, M, itens) {
    var tela = caixa.querySelector('.mt-tela'), musica = new Audio(), relogio = null, dados = null, fita = null;
    var fotos = {}, filmes = {}, pedidos = [];

    function encolhe() { tela.style.transform = 'scale(' + caixa.clientWidth / 1080 + ')'; }
    new ResizeObserver(encolhe).observe(caixa);
    encolhe();

    // Enquanto a foto grande não está pronta vê-se a miniatura
    function foto(id) {
      var item = itens[id];
      if (item.video) return item.capa || item.miniatura;
      if (!fotos[id]) {
        fotos[id] = item.miniatura;
        var i = new Image();
        i.onload = function () {
          var e = Math.min(1, LADO / Math.max(i.naturalWidth, i.naturalHeight));
          if (e === 1) return troca(item.url);
          var c = document.createElement('canvas');
          c.width = Math.round(i.naturalWidth * e); c.height = Math.round(i.naturalHeight * e);
          c.getContext('2d').drawImage(i, 0, 0, c.width, c.height);
          c.toBlob(function (b) { if (b) troca(URL.createObjectURL(b)); }, 'image/jpeg', 0.88);
        };
        var troca = function (url) {
          var nova = new Image(), antes = fotos[id];
          nova.src = url;
          nova.decode().then(function () {
            fotos[id] = nova.src;
            tela.querySelectorAll('img').forEach(function (x) { if (x.getAttribute('src') === antes) x.src = nova.src; });
          }).catch(function () {});
        };
        i.src = item.url;
      }
      return fotos[id];
    }

    // ---------- os vídeos: um por cena, copiado para os <canvas> que o motor pedir ----------
    function filme(i) {
      if (!filmes[i]) {
        var v = document.createElement('video');
        v.muted = true; v.playsInline = true; v.preload = 'auto';
        v.src = itens[dados.cenas[i].id].url;
        v.currentTime = Math.max(0, dados.cenas[i].inicio - M.folga);
        filmes[i] = { v: v, usado: true };
      }
      return filmes[i];
    }
    function parteDe(i) { return fita.partes.filter(function (p) { return p.cena === i; })[0]; }
    var motor = window.MontagemMotor.novo(tela, M, itens, {
      foto: function (i) { return foto(dados.cenas[i].id); },
      capa: function (i) { return itens[dados.cenas[i].id].miniatura; },
      vivo: function (i, T) { var p = parteDe(i); return T >= p.de / FPS - M.folga && T <= p.ate / FPS + M.folga; },
      quadro: function (i) {
        var c = document.createElement('canvas'), r = itens[dados.cenas[i].id].razao, e = Math.min(1, 1280 / Math.max(1080, 1080 * r));
        c.width = Math.round((r < 1 ? 720 : 1080) * e); c.height = Math.round(c.width / r);
        return c;
      },
      poeQuadro: function (c, i, t) { pedidos.push([c, i, t]); },
    });

    function pinta(T, corre, comSom) {
      pedidos = [];
      var k = motor.quadro(T);
      Object.keys(filmes).forEach(function (i) { filmes[i].usado = false; });
      pedidos.forEach(function (p) {
        var c = p[0], i = p[1], f = filme(i), v = f.v, alvo = Math.max(0, Math.min(itens[dados.cenas[i].id].duracao - 0.05, dados.cenas[i].inicio + p[2]));
        if (!f.usado) {
          f.usado = true;
          if (Math.abs(v.currentTime - alvo) > (corre ? 0.3 : 0.05) && !v.seeking) v.currentTime = alvo;
          v.muted = !(comSom && dados.som && fita.partes[k].cena === i);
          if (corre && v.paused && alvo > 0) v.play().catch(function () {});
          if (!corre || alvo === 0) v.pause();
          if (!corre) v.onseeked = function () { if (relogio === null) copia(c, i, v); }; // parado: pinta quando o segundo certo abrir
        }
        copia(c, i, v);
      });
      Object.keys(filmes).forEach(function (i) { if (!filmes[i].usado) filmes[i].v.pause(); });
      // o vídeo da cena seguinte vai abrindo
      var seguinte = corre && fita.partes[k + 1];
      if (seguinte && seguinte.tipo === 'cena' && itens[dados.cenas[seguinte.cena].id].video && seguinte.de / FPS - T < 2) filme(seguinte.cena);
      return k;
    }
    function copia(c, i, v) {
      var x = c.getContext('2d');
      if (v.readyState >= 2) { x.drawImage(v, 0, 0, c.width, c.height); c.pintado = true; return; }
      if (c.pintado) return;
      var img = new Image();
      img.onload = function () { if (!c.pintado) x.drawImage(img, 0, 0, c.width, c.height); };
      img.src = foto(dados.cenas[i].id);
      c.pintado = true;
    }

    var eu = {
      para: function () {
        cancelAnimationFrame(relogio); relogio = null; musica.pause();
        Object.keys(filmes).forEach(function (i) { filmes[i].v.pause(); });
      },
      vazio: function () { eu.para(); tela.textContent = ''; },
      prepara: function (d, ritmo) {
        eu.para();
        Object.keys(filmes).forEach(function (i) { filmes[i].v.onseeked = null; filmes[i].v.removeAttribute('src'); filmes[i].v.load(); });
        filmes = {};
        dados = JSON.parse(JSON.stringify(d));
        fita = window.MontagemMotor.linha(M, dados, itens, ritmo);
        motor.prepara(dados, fita);
        return fita;
      },
      // Uma parte só, parada (enquanto se escreve) ou a repetir-se
      parte: function (d, ritmo, quem, parada) {
        eu.prepara(d, ritmo);
        var p = fita.partes.filter(function (p) { return p.tipo === quem || p.cena === quem; })[0];
        if (!p) return eu.vazio();
        var de = p.de / FPS, dura = (p.ate - p.de) / FPS, inicio = performance.now();
        if (parada) { pinta(de + dura * 0.75, false); return; }
        (function anda() { pinta(de + mod((performance.now() - inicio) / 1000, dura), true); relogio = requestAnimationFrame(anda); })();
      },
      tudo: function (d, ritmo, url, cada, fim) {
        eu.prepara(d, ritmo);
        var fim_s = fita.total / FPS;
        var comeca = function () {
          var inicio = performance.now(), antes = null;
          (function anda() {
            var T = (performance.now() - inicio) / 1000;
            if (T >= fim_s) { eu.para(); return fim(); }
            var k = pinta(T, true, true);
            if (k !== antes) { antes = k; cada(k < 0 ? null : fita.partes[k]); }
            if (T > fim_s - 2) musica.volume = Math.max(0, (d.som ? 0.35 : 1) * (fim_s - T) / 2);
            relogio = requestAnimationFrame(anda);
          })();
        };
        pinta(0, false);
        if (!url) return comeca();
        relogio = 1; // já conta como "a tocar", para se poder parar enquanto a música abre
        musica.src = url; musica.loop = true; musica.volume = d.som ? 0.35 : 1;
        var vai = function () { if (relogio === 1) comeca(); };
        musica.onloadedmetadata = function () { musica.currentTime = fita.musica; };
        musica.play().then(vai, vai);
      },
    };
    return eu;
  }
  window.EnsaioMontagem = { palco: palco };
})();
