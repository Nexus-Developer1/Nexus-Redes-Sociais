/* O motor das montagens (28 dez): desenha qualquer instante do vídeo numa tela de 1080×1920. É o mesmo código no ensaio do
   editor (public/js/montagem-ensaio.js, ao vivo) e no servidor (App\Services\MontagemVideo, que fotografa quadro a quadro), por
   isso o ensaio e o vídeo final são iguais.

   Cada estilo é uma função do tempo: diz o que está no ecrã naquele instante (fotos, caixas, frases) e não guarda nada de um
   quadro para o outro. A chave de cada elemento ('f1', 'titulo'…) serve só para o aproveitar no quadro seguinte. */
(function () {
  'use strict';
  var W = 1080, H = 1920, FPS = 30;
  var VERDE = '#00b147', NEON = '#3dff7a', MARCA = '#004d31', ESCURO = '#03180c', CREME = '#f4f1ea';
  var LEMA = 'We make IT for you', SITE = 'nexus-solutions.pt';

  // ---------- contas ----------
  function mod(a, b) { return ((a % b) + b) % b; }
  function c01(u) { return u < 0 ? 0 : u > 1 ? 1 : u; }
  function v(t, ini, dura) { return c01((t - ini) / dura); }
  function mistura(a, b, u) { return a + (b - a) * u; }
  function sai(u) { return 1 - Math.pow(1 - u, 3); }
  function forte(u) { return 1 - Math.pow(1 - u, 5); }
  function suave(u) { return u * u * (3 - 2 * u); }
  function rapido(u) { return u < 0.5 ? 8 * u * u * u * u : 1 - Math.pow(-2 * u + 2, 4) / 2; }
  function mola(u) { return 1 + 2.7 * Math.pow(u - 1, 3) + 1.7 * Math.pow(u - 1, 2); }
  function acaso(n) { var x = Math.sin(n * 127.1 + 311.7) * 43758.5453; return x - Math.floor(x); } // sempre o mesmo para o mesmo n
  function lado(n) { return acaso(n) * 2 - 1; }
  function palavras(t) { return t && t.trim() ? t.trim().split(/\s+/) : []; }
  // "Baralhar efeitos": começa noutro sítio da lista e, nas ímpares, anda ao contrário
  function vez(i, n, variacao) { var k = mod(i + Math.floor(variacao / 2), n); return variacao % 2 ? n - 1 - k : k; }
  /* O maior tamanho de letra em que o texto cabe na largura e nas linhas dadas. "f" é a largura média de cada letra. */
  function cabe(texto, largura, linhas, maximo, f) {
    var maior = palavras(texto).reduce(function (m, p) { return Math.max(m, p.length); }, 1);
    return Math.round(Math.min(maximo, largura / (maior * f), linhas === 1 ? largura / (texto.length * f) : largura * linhas / (texto.length * f * 1.22)));
  }

  // ---------- a linha do tempo: a mesma conta de App\Support\LinhaMontagem::fazer ----------
  function linha(M, d, itens, ritmo) {
    var batida = ritmo && ritmo.bpm ? 60 / ritmo.bpm : null, partes = [], t = 0;
    if (d.abertura) { partes.push({ tipo: 'abertura', de: 0, ate: Math.round(M.abertura * FPS) }); t = M.abertura; }
    var compasso = t;
    d.cenas.forEach(function (c, i) {
      var item = itens[c.id], n = palavras(c.texto).length, dura = c.duracao;
      if (n) dura = Math.max(dura, M.ler[0] + M.ler[1] * n);
      if (item.video) dura = Math.min(dura, Math.max(c.duracao, item.duracao - c.inicio));
      if (batida) {
        var b = Math.max(1, Math.round(dura / batida));
        if (item.video) while (b > 1 && c.inicio + b * batida > item.duracao) b--;
        dura = b * batida;
      }
      var de = Math.round(t * FPS);
      t += dura;
      partes.push({ tipo: 'cena', cena: i, de: de, ate: Math.round(t * FPS) });
    });
    if (d.fecho) { var f = Math.round(t * FPS); t += M.fecho; partes.push({ tipo: 'fecho', de: f, ate: Math.round(t * FPS) }); }
    var musica = (ritmo ? ritmo.forte : 0) - compasso;
    while (musica < 0) musica = batida ? musica + 4 * batida : 0;
    return { partes: partes, total: partes.length ? partes[partes.length - 1].ate : 0, batida: batida, compasso: compasso, musica: musica };
  }

  // ---------- os elementos ----------
  var SEM_PX = { opacity: 1, zIndex: 1, fontWeight: 1, lineHeight: 1 };
  function veste(no, css) {
    var antes = no.css, k, x;
    for (k in css) {
      x = css[k];
      if (typeof x === 'number' && !SEM_PX[k]) x = Math.round(x * 100) / 100 + 'px';
      if (antes[k] !== x) { if (k.charAt(0) === '-') no.el.style.setProperty(k, x); else no.el.style[k] = x; }
      css[k] = x;
    }
    for (k in antes) if (!(k in css)) { if (k.charAt(0) === '-') no.el.style.removeProperty(k); else no.el.style[k] = ''; }
    no.css = css;
  }
  /* x, y: o centro; w, h: o tamanho; r, rx, ry: rotações; s: escala. O resto é CSS. */
  function sitio(o) {
    var css = { position: 'absolute' }, k, t = '';
    if ('x' in o || 'y' in o) {
      css.left = 0; css.top = 0;
      t = 'translate(' + num((o.x || 0) - (o.w || 0) / 2) + 'px,' + num((o.y || 0) - (o.h || 0) / 2) + 'px)';
    }
    if (o.antes) t += ' ' + o.antes;
    if (o.ry) t += ' rotateY(' + num(o.ry) + 'deg)';
    if (o.rx) t += ' rotateX(' + num(o.rx) + 'deg)';
    if (o.r) t += ' rotate(' + num(o.r) + 'deg)';
    if (o.s != null && o.s !== 1) t += ' scale(' + num(o.s) + ')';
    if (t) css.transform = t;
    if (o.w != null) css.width = o.w;
    if (o.h != null) css.height = o.h;
    for (k in o) if (!/^(x|y|w|h|r|rx|ry|s|antes|zoom|luz|quadro|fx|fy|parado)$/.test(k)) css[k] = o[k];
    return css;
  }
  function num(n) { return Math.round(n * 1000) / 1000; }

  function Motor(tela, M, itens, opcoes) {
    var quadroAtual = 0, dados = null, fita = null, T = 0;
    tela.style.cssText += ';position:absolute;width:1080px;height:1920px;overflow:hidden;background:#000;color:#fff';

    function Grupo(el) {
      this.el = el; this.filhos = {}; this.n = 0;
    }
    Grupo.prototype.no = function (chave, marca, faz) {
      var f = this.filhos[chave];
      if (f && f.marca !== marca) { f.el.remove(); f = null; }
      if (!f) {
        f = this.filhos[chave] = new Grupo(document.createElement('div'));
        f.marca = marca; f.css = {};
        if (faz) faz(f);
        this.el.appendChild(f.el);
      }
      f.usado = quadroAtual; f.n = 0;
      return f;
    };
    Grupo.prototype.poe = function (f, o) { var css = sitio(o); css.zIndex = ++this.n; veste(f, css); return f; };
    Grupo.prototype.grupo = function (chave, o) { return this.poe(this.no(chave, 'grupo'), o || {}); };
    Grupo.prototype.caixa = Grupo.prototype.grupo;
    /* A foto ou o vídeo da cena i. quadro: respeita o enquadramento escolhido; zoom e fx/fy: que parte se vê;
       luz: de 0 a 1, para a escurecer (sobre fundo escuro; muito mais rápido do que um filtro). */
    Grupo.prototype.media = function (chave, i, o) {
      var cena = dados.cenas[i], item = itens[cena.id], vivo = item.video && !o.parado && opcoes.vivo(i, T);
      var inteiro = o.quadro && cena.enquadramento === 'inteiro' && item.razao > 0.6;
      var f = this.no(chave, 'media' + i + (vivo ? 'v' : 'p') + (inteiro ? 'i' : ''), function (f) {
        f.el.style.overflow = 'hidden';
        if (inteiro) f.fundo = f.el.appendChild(imagem(opcoes.capa(i)));
        f.img = f.el.appendChild(vivo ? opcoes.quadro(i) : imagem(opcoes.foto(i)));
        if (f.fundo) f.fundo.style.cssText = 'position:absolute;left:-1%;top:-1%;width:10.2%;height:10.2%;object-fit:cover;transform:scale(10);transform-origin:0 0;filter:blur(3px) brightness(.55)';
      });
      if (vivo) opcoes.poeQuadro(f.img, i, T - x_(i));
      var esq = cena.enquadramento === 'esquerda' ? 0 : cena.enquadramento === 'direita' ? 100 : 50;
      var img = 'position:absolute;inset:0;width:100%;height:100%;object-fit:' + (inteiro ? 'contain' : 'cover') + ';object-position:' + (o.fx != null ? o.fx : esq) + '% ' + (o.fy != null ? o.fy : 50) + '%'
        + (o.zoom && o.zoom !== 1 ? ';transform:scale(' + num(o.zoom) + ')' : '') + (o.luz != null ? ';opacity:' + num(o.luz) : '');
      if (f.imgCss !== img) { f.imgCss = img; f.img.style.cssText = img; }
      return this.poe(f, o);
    };
    /* Uma frase, palavra a palavra: por(j, n) dá o CSS de cada uma. */
    Grupo.prototype.texto = function (chave, texto, o, por, partida) {
      var ps = partida || palavras(texto);
      var f = this.no(chave, 'texto:' + ps.join(' '), function (f) {
        f.ps = ps.map(function (p) {
          var s = document.createElement('span');
          s.textContent = p; s.style.display = 'inline-block';
          f.el.appendChild(s);
          if (!partida) f.el.appendChild(document.createTextNode(' '));
          return { el: s, css: {} };
        });
      });
      f.ps.forEach(function (p, j) { var css = por ? sitio(por(j, ps.length)) : {}; delete css.position; css.display = 'inline-block'; if (partida) css.whiteSpace = 'pre'; veste(p, css); });
      return this.poe(f, o);
    };
    /* O logótipo oficial: branco, ou com a cor dele nos fundos claros. */
    Grupo.prototype.logo = function (chave, o) {
      var claro = o.claro; delete o.claro;
      var w = o.w || 250; o.w = w; o.h = w * 0.33;
      var f = this.no(chave, 'logo' + (claro ? 'v' : 'b'), function (f) {
        var i = f.el.appendChild(imagem(M.logo)), s = f.el.appendChild(document.createElement('span'));
        i.style.cssText = 'display:block;width:100%;height:auto;' + (claro ? '' : 'filter:brightness(0) invert(1)');
        s.textContent = 'IT SOLUTIONS';
        f.sub = s;
      });
      f.sub.style.cssText = 'display:block;text-align:center;white-space:nowrap;font:600 ' + w * 0.072 + 'px Rajdhani;letter-spacing:' + w * 0.0376 + 'px;padding-left:' + w * 0.036 + 'px;margin-top:' + w * 0.024 + 'px;color:' + (claro ? MARCA : '#fff');
      return this.poe(f, o);
    };
    Grupo.prototype.varre = function () {
      for (var k in this.filhos) {
        var f = this.filhos[k];
        if (f.usado !== quadroAtual) { f.el.remove(); delete this.filhos[k]; } else f.varre();
      }
    };
    /* O autocolante da cena (App\Support\Autocolantes): salta ao entrar, mexe-se com a música e sai antes do corte. */
    var LADO = 330;
    function autocolante(g, x) {
      var c = x.p.tipo === 'cena' ? dados.cenas[x.p.i] : null, a = c && M.autocolantes[c.autocolante], t = x.p.t - 0.1;
      if (a && dados.estilo === 'letras' && x.p.texto) t -= Math.min(x.p.d * 0.5, 0.3 * palavras(x.p.texto).length) + 0.3; // primeiro as palavras
      if (!a || t < 0) return;
      var dir = c.canto.indexOf('direita') > 0, some = x.k === x.ultima ? 1 : c01((x.p.d - x.p.t) / 0.15);
      var f = g.no('autocolante' + x.k, c.autocolante, function (f) {
        f.el.style.overflow = 'hidden';
        f.img = f.el.appendChild(imagem(a.url));
        f.img.style.cssText = 'position:absolute;left:0;top:0;width:' + 8 * LADO + 'px;height:auto;max-width:none';
      });
      var q = mod(Math.floor(t * 24 + 0.01) + (a.desde || 0), a.quadros);
      f.img.style.transform = 'translate(' + -(q % 8) * LADO + 'px,' + -Math.floor(q / 8) * LADO + 'px)';
      g.poe(f, { x: dir ? 860 : 220, y: (c.canto.indexOf('cima') === 0 ? 470 : 930) + 8 * Math.sin(t * 2.4), w: LADO, h: LADO, r: (dir ? 7 : -7) + 30 * (dir ? 1 : -1) * (1 - forte(v(t, 0, 0.4))),
        s: Math.max(0, mola(v(t, 0, 0.35))) * some * (1 + 0.1 * x.b), filter: 'drop-shadow(0 10px 18px rgba(0,0,0,.45))' });
    }
    function imagem(url) { var i = document.createElement('img'); i.decoding = 'sync'; i.src = url; i.alt = ''; i.draggable = false; return i; }
    // o segundo em que começa a cena i (o relógio do vídeo dela)
    function x_(i) { return (fita.partes.filter(function (p) { return p.cena === i; })[0] || { de: 0 }).de / FPS; }

    var raiz = new Grupo(tela);
    return {
      prepara: function (d, f) {
        raiz.filhos = {}; tela.textContent = '';
        var svg = document.createElement('div');
        svg.style.cssText = 'position:absolute;width:0;height:0;overflow:hidden';
        svg.innerHTML = '<svg width="0" height="0"><filter id="mt-x" x="-20%" width="140%"><feGaussianBlur stdDeviation="34 0"/></filter><filter id="mt-y" y="-20%" height="140%"><feGaussianBlur stdDeviation="0 34"/></filter>'
          + '<filter id="mt-r"><feColorMatrix values="1 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 1 0"/></filter><filter id="mt-c"><feColorMatrix values="0 0 0 0 0 0 1 0 0 0 0 0 1 0 0 0 0 0 1 0"/></filter></svg>';
        tela.appendChild(svg);
        dados = d; fita = f;
      },
      quadro: function (tempo) {
        quadroAtual++; T = tempo; raiz.n = 0;
        var x = instante(dados, fita, T);
        if (x.k >= 0) { ESTILOS[dados.estilo](raiz, x); autocolante(raiz, x); }
        raiz.varre();
        return x.k;
      },
    };
  }

  /* O que cada estilo precisa de saber sobre o instante T. */
  function instante(d, fita, T) {
    var partes = fita.partes, n = d.cenas.length, variacao = d.variacao || 0;
    function parte(k) {
      var p = partes[k];
      if (!p) return null;
      var c = p.tipo === 'cena' ? d.cenas[p.cena] : null, dura = (p.ate - p.de) / FPS, t = T - p.de / FPS;
      return { k: k, tipo: p.tipo, i: c ? p.cena : null, t: t, d: dura, q: c01(t / dura), texto: c ? c.texto.trim() : p.tipo === 'abertura' ? d.abertura : '' };
    }
    var k = -1;
    partes.forEach(function (p, j) { if (T * FPS >= p.de - 0.001) k = j; });
    var fase = fita.batida ? mod(T - fita.compasso, fita.batida) : null, p = parte(k);
    return {
      T: T, k: k, p: p, n: n, parte: parte, ultima: partes.length - 1,
      // sem música, a "batida" é cada corte
      b: fase === null ? Math.exp(-6 * (p ? p.t : 9)) : Math.exp(-6 * fase), nb: fase === null ? k : Math.floor((T - fita.compasso) / fita.batida + 0.0001),
      batida: fita.batida || 0.5,
      cena: function (j) { return mod(j, n); },
      vez: function (i, m) { return vez(i, m, variacao); }, variacao: variacao,
      /* Perto de um corte (h segundos para cada lado): u vai de 0 a 1 e o corte é a meio. */
      corte: function (h) {
        for (var j = Math.max(1, k); j <= k + 1 && j < partes.length; j++) {
          var c = partes[j].de / FPS, m = Math.min(h, (partes[j].ate - partes[j].de) / FPS / 3, (partes[j - 1].ate - partes[j - 1].de) / FPS / 3);
          if (Math.abs(T - c) < m) return { u: (T - c + m) / (2 * m), a: j - 1, b: j, n: j - 1 };
        }
        return null;
      },
      /* Em que cena vai a "câmara": 0, 1, 2…, a passar de uma para a outra em "dura" segundos. A abertura é -1, o fecho é n. */
      posicao: function (dura, curva) {
        if (!p) return -1;
        var alvo = p.tipo === 'abertura' ? -1 : p.tipo === 'fecho' ? n : p.i;
        if (k === 0) return alvo;
        return alvo - 1 + curva(v(p.t, 0, Math.min(dura, p.d * 0.6)));
      },
    };
  }

  // ---------- peças comuns ----------
  function cheio(o) { o.x = W / 2 + (o.dx || 0); o.y = H / 2 + (o.dy || 0); delete o.dx; delete o.dy; o.w = W; o.h = H; return o; }
  function tudo(o) { o.left = 0; o.top = 0; o.width = W; o.height = H; return o; }
  function escurece(g, chave, cor) { return g.caixa(chave, tudo({ background: cor })); }
  function gradiente(g, forca) { return escurece(g, 'sombra', 'linear-gradient(180deg,rgba(1,13,6,.55) 0%,rgba(1,13,6,0) 20%,rgba(1,13,6,0) 55%,rgba(1,13,6,' + forca + ') 100%)'); }
  /* O fecho: logótipo, lema e site, sempre certos; muda o fundo e como entram. */
  function fecho(g, t, o) {
    var e = o.entra || function (u) { return { s: mistura(0.6, 1, mola(u)), opacity: c01(u * 3) }; };
    var a = e(v(t, 0.05, 0.45)), b = e(v(t, 0.25, 0.45)), c = e(v(t, 0.4, 0.45));
    g.logo('fl', junta({ x: 540, y: 830, w: 560, claro: o.claro }, a));
    g.texto('fm', LEMA, junta({ x: 540, y: 1050, w: 1000, h: 90, textAlign: 'center', font: '700 72px Rajdhani', color: o.lema || NEON }, b));
    g.texto('fs', SITE, junta({ x: 540, y: 1150, w: 1000, h: 60, textAlign: 'center', font: '600 48px Rajdhani', color: o.claro ? MARCA : '#fff' }, c));
  }
  function junta(a, b) { for (var k in b) a[k] = b[k]; return a; }
  var CONTORNO = { webkitTextStroke: '14px #03180c', paintOrder: 'stroke fill' };
  function furos(cor) { // os furos dos lados do rolo de filme
    return 'url("data:image/svg+xml,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="64" height="118"><rect x="9" y="27" width="46" height="64" rx="11" fill="' + cor + '"/></svg>') + '")';
  }
  var GRAO = 'url("' + new URL('grao.png', document.currentScript.src).href + '")';
  var CORACAO = 'url("data:image/svg+xml,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path fill="#fff" d="M12 21s-7.5-4.6-10-9.2C.3 8.500 1.800 4.500 5.600 4.100 8.300 3.800 10.500 5.200 12 7.300c1.500-2.100 3.700-3.500 6.400-3.200 3.800.4 5.300 4.400 3.600 7.700C19.500 16.400 12 21 12 21z"/></svg>') + '")';

  var ESTILOS = {
    // ---------- Batida: a imagem inteira aos saltos com a música, legendas à CapCut ----------
    batida: function (g, x) {
      function lamina(g, k) {
        var p = x.parte(k);
        if (p.tipo === 'fecho') { escurece(g, 'fundo', 'radial-gradient(circle at 50% 45%,#00763a,#03180c 70%)'); fecho(g, p.t, {}); return; }
        var passo = x.batida / 2, i, z, r;
        if (p.tipo === 'abertura') {
          var vz = Math.max(0, Math.floor(p.t / passo)), u = mod(p.t, passo) / passo;
          i = x.cena(vz);
          g.media('r' + i, i, cheio({ parado: 1, s: 1.32 - 0.2 * forte(u), r: (vz % 2 ? 4 : -4) * (1 - forte(u)), filter: 'brightness(.5) saturate(1.3)' }));
          titulo(g, p);
          return;
        }
        i = p.i;
        z = 1.04 + 0.08 * p.q + 0.13 * x.b; r = (x.nb % 2 ? 1 : -1) * 1.8 * x.b;
        g.media('f', i, cheio({ quadro: 1, s: z, r: r, filter: 'contrast(1.08) saturate(1.25)' }));
        // o eco: a mesma imagem maior e transparente, só no instante da batida
        if (x.b > 0.12) g.media('eco', i, cheio({ quadro: 1, s: z + 0.22 * (1 - x.b) + 0.05, r: -r, opacity: 0.5 * x.b, mixBlendMode: 'screen' }));
        gradiente(g, 0.4);
        legenda(g, p);
      }
      function titulo(g, p) {
        g.texto('titulo', p.texto, { left: 50, width: 980, top: 960, transform: 'translateY(-50%) rotate(-3deg)', textAlign: 'center', font: '400 ' + cabe(p.texto, 940, 3, 300, 0.5) + 'px Anton', lineHeight: 1.12, textTransform: 'uppercase', paintOrder: 'stroke fill', webkitTextStroke: '20px #03180c' },
          function (j, n) { var u = v(p.t, 0.1 + 0.18 * j, 0.22); return { s: mistura(2.6, 1, forte(u)), opacity: c01(u * 4), color: j === n - 1 ? NEON : '#fff', margin: '0 .06em' }; });
      }
      function legenda(g, p) {
        if (!p.texto) return;
        var n = palavras(p.texto).length, cada = Math.min(0.34, (p.d - 0.25) / n);
        g.texto('legenda', p.texto, junta({ left: 60, width: 960, top: 1240, transform: 'translateY(-50%)', textAlign: 'center', font: '400 ' + cabe(p.texto, 900, 3, 150, 0.5) + 'px Anton', lineHeight: 1.2, textTransform: 'uppercase' }, CONTORNO),
          function (j) { var t = p.t - 0.06 - cada * j, agora = t >= 0 && (t < cada || j === n - 1); return { opacity: t < 0 ? 0 : 1, s: t < 0 ? 0.6 : (agora ? 1.1 : 1) * mistura(1.35, 1, forte(c01(t / 0.16))), color: agora ? NEON : '#fff', margin: '0 .08em' }; });
      }
      var c = x.corte(0.2);
      if (!c) lamina(g.grupo('l' + x.k, tudo({ overflow: 'hidden' })), x.k);
      else {
        var tipo = ['atravessa', 'chicote', 'gira', 'sobe', 'flash', 'chicote2'][c.n ? x.vez(c.n, 6) : 4], u = c.u, e = rapido(u), a = {}, b = {};
        if (tipo === 'chicote' || tipo === 'chicote2') { var s = tipo === 'chicote' ? -1 : 1; a = { transform: 'translateX(' + s * W * e + 'px)' }; b = { transform: 'translateX(' + -s * W * (1 - e) + 'px)' }; a.filter = b.filter = 'url(#mt-x)'; }
        else if (tipo === 'sobe') { a = { transform: 'translateY(' + -H * e + 'px)' }; b = { transform: 'translateY(' + H * (1 - e) + 'px)' }; a.filter = b.filter = 'url(#mt-y)'; }
        else if (tipo === 'gira') { a = u < 0.5 ? { transform: 'rotate(' + 50 * u * u * 4 + 'deg) scale(' + (1 + 1.6 * u * 2) + ')', filter: 'blur(' + 16 * u + 'px)' } : null; b = u < 0.5 ? null : { transform: 'rotate(' + -50 * Math.pow(2 - 2 * u, 2) + 'deg) scale(' + (1 + 1.6 * (2 - 2 * u)) + ')', filter: 'blur(' + 16 * (1 - u) + 'px)' }; }
        else if (tipo === 'atravessa') { a = { transform: 'scale(' + (1 + 3 * e) + ')', opacity: 1 - v(u, 0.4, 0.4), filter: 'blur(' + 14 * u + 'px)' }; b = { transform: 'scale(' + mistura(0.55, 1, e) + ')' }; }
        else { a = u < 0.5 ? {} : null; b = u < 0.5 ? null : {}; }
        // no "atravessa" a seguinte vê-se através da que sai; nos outros a ordem não conta
        if (b && tipo === 'atravessa') lamina(g.grupo('l' + c.b, tudo(junta({ overflow: 'hidden' }, b))), c.b);
        if (a) lamina(g.grupo('l' + c.a, tudo(junta({ overflow: 'hidden' }, a))), c.a);
        if (b && tipo !== 'atravessa') lamina(g.grupo('l' + c.b, tudo(junta({ overflow: 'hidden' }, b))), c.b);
        if (tipo === 'flash') g.caixa('flash', tudo({ background: '#fff', opacity: 1 - Math.abs(2 * u - 1) }));
      }
      if (x.p.tipo !== 'fecho') g.logo('logo', { x: 540, y: 180 });
    },

    // ---------- Ecrã dividido: várias imagens ao mesmo tempo, e uma delas abre até encher ----------
    dividido: function (g, x) {
      var LINHA = 14;
      function inteira(g, k) {
        var p = x.parte(k);
        if (p.tipo === 'cena') g.media('m', p.i, cheio({ s: 1.02 }));
        else if (p.tipo === 'abertura') abre(g, p);
      }
      function abre(g, p) {
        escurece(g, 'preto', '#fff');
        // três faixas inclinadas que não param, cada uma para seu lado
        for (var f = 0; f < 4; f++) {
          var gg = g.grupo('faixa' + f, { left: -200, top: f * 484, width: 1480, height: 470, overflow: 'hidden' });
          for (var j = 0; j < 5; j++) gg.media('m' + j, x.cena(f + j), { parado: 1, left: 0, top: 0, width: 400, height: 470, transform: 'translateX(' + (mod(j * 414 + (f % 2 ? -1 : 1) * p.t * 260, 5 * 414) - 414) + 'px)' });
        }
        var u = forte(v(p.t, 0.15, 0.4));
        g.caixa('barra', { left: 0, top: 960 - 210 * u, width: W, height: 420 * u, background: VERDE });
        if (u > 0.3) g.texto('titulo', p.texto, { left: 40, width: 1000, top: 960, transform: 'translateY(-50%)', textAlign: 'center', font: '700 ' + cabe(p.texto, 940, 2, 230, 0.56) + 'px Rajdhani', lineHeight: 1, textTransform: 'uppercase' },
          function (j) { var w = forte(v(p.t, 0.3 + 0.1 * j, 0.35)); return { x: 0, y: 120 * (1 - w), opacity: w }; });
      }
      var p = x.p, i = p.i;
      if (p.tipo === 'abertura') { abre(g, p); g.logo('logo', { x: 540, y: 1770, filter: 'drop-shadow(0 2px 14px rgba(0,0,0,.8))' }); return; }
      var ent = 0.34, abreEm = Math.max(0.5, p.d * 0.42), u;
      if (p.t < 0.6 && x.k > 0) inteira(g.grupo('antes', tudo({})), x.k - 1); // por baixo, a cena anterior
      if (p.tipo === 'fecho') {
        ['#03180c', VERDE, MARCA].forEach(function (cor, f) { var w = forte(v(p.t, f * 0.08, 0.4)); g.caixa('f' + f, { left: 0, top: 0, width: W, height: H, background: cor, transform: 'translateY(' + (f % 2 ? -1 : 1) * H * (1 - w) + 'px)' }); });
        fecho(g, p.t - 0.3, { lema: '#fff' });
        return;
      }
      u = suave(v(p.t, abreEm, 0.38));
      var jeito = x.vez(i, 3), w;
      if (jeito === 0) { // três faixas ao alto umas das outras; abre a do meio
        var alt = (H - 2 * LINHA) / 3, meia = mistura(alt / 2, H / 2, u);
        [[0, -meia - LINHA - alt / 2, 1], [1, 0, 0], [2, meia + LINHA + alt / 2, 2]].forEach(function (f) {
          w = forte(v(p.t, f[0] * 0.07, ent));
          var alto = f[2] === 0 ? 2 * meia : alt;
          g.media('p' + f[2], x.cena(i + f[2]), { parado: f[2] !== 0, x: 540 + (f[0] % 2 ? -1 : 1) * W * (1 - w), y: 960 + f[1], w: W, h: alto, zoom: 1.02 + 0.1 * p.q + 0.05 * x.b, outline: LINHA + 'px solid #fff' });
        });
      } else if (jeito === 1) { // duas colunas em sentidos contrários; abre a da esquerda
        var lg = (W - LINHA) / 2, esq = mistura(lg, W, u);
        w = forte(v(p.t, 0.04, ent + 0.1));
        var dir = g.grupo('dir', { left: esq + LINHA, top: 0, width: lg, height: H, overflow: 'hidden', transform: 'translateY(' + H * (1 - w) + 'px)', background: '#fff' });
        for (var j = 1; j < 4; j++) dir.media('d' + j, x.cena(i + j), { parado: 1, left: 0, top: 0, width: lg, height: 950, transform: 'translateY(' + ((j - 1) * 964 - 420 * p.q) + 'px)' });
        w = forte(v(p.t, 0, ent + 0.1));
        g.media('p0', i, { x: esq / 2, y: 960 - H * (1 - w), w: esq, h: H, zoom: 1.02 + 0.1 * p.q + 0.05 * x.b, outline: LINHA + 'px solid #fff' });
      } else { // quatro janelas que saltam; abre uma delas
        var a = (W - LINHA) / 2, b = (H - LINHA) / 2, qual = i % 4;
        for (var q = 0; q < 5; q++) {
          var f = q === 4 ? qual : q;
          if (q === qual) continue; // a que abre fica por cima das outras
          var cx = f % 2 ? W - a / 2 : a / 2, cy = f > 1 ? H - b / 2 : b / 2, z = f === qual ? u : 0;
          w = mola(v(p.t, 0.07 * f, 0.36));
          g.media('p' + f, x.cena(i + mod(f - qual, 4)), { parado: f !== qual, x: mistura(cx, 540, z), y: mistura(cy, 960, z), w: mistura(a, W, z), h: mistura(b, H, z), s: Math.max(0, w), zoom: 1.02 + 0.1 * p.q + 0.05 * x.b, outline: LINHA + 'px solid #fff' });
        }
      }
      if (p.texto) {
        var e = forte(v(p.t, 0.2, 0.4)), s = i % 2 ? 1 : -1, faixa = g.grupo('faixa', { left: -60, top: 1240, width: 1200, height: 300, transform: 'translateX(' + s * 1300 * (1 - e) + 'px) rotate(-4deg)' });
        faixa.caixa('v', { left: 0, top: 40, width: 1200, height: 210, background: VERDE });
        faixa.texto('t', p.texto, { left: 110, width: 980, top: 145, transform: 'translateY(-50%)', textAlign: 'center', font: '700 ' + cabe(p.texto, 940, 2, 150, 0.58) + 'px Rajdhani', lineHeight: 0.98, textTransform: 'uppercase' });
        faixa.texto('m', (p.texto + '  ›››  ').repeat(8), { left: 0, top: 250, width: 6000, height: 50, background: '#fff', color: MARCA, font: '700 34px Rajdhani', lineHeight: '50px', whiteSpace: 'nowrap', textTransform: 'uppercase', transform: 'translateX(' + num(-700 - s * 150 * p.t) + 'px)' });
      }
      g.logo('logo', { x: 540, y: 180, filter: 'drop-shadow(0 2px 14px rgba(0,0,0,.8))' });
    },

    // ---------- Parede de fotos: a câmara voa sobre uma parede com todas as imagens ----------
    parede: function (g, x) {
      var L = 760, A = 980, FOLGA = 46, COLUNAS = 4, p = x.p, pos = x.posicao(0.7, suave);
      var ordem = [1, 2, 0, 2, 3, 1, 0, 3];
      function alvo(j) { // onde está cada cena na parede
        if (j < 0) return { x: 1.5, y: 1, s: 0.42 };
        if (j >= x.n) return { x: 1.5, y: x.n - 2, s: 0.36 };
        return { x: ordem[x.vez(j, 8)], y: j, s: 1.12 };
      }
      var de = alvo(Math.floor(pos)), para = alvo(Math.ceil(pos)), f = pos - Math.floor(pos), longe = Math.sin(Math.PI * f);
      var cx = mistura(de.x, para.x, f), cy = mistura(de.y, para.y, f), s = mistura(de.s, para.s, f) * (1 - 0.42 * longe * (p.tipo === 'cena' ? 1 : 0)) + 0.03 * x.b;
      if (p.tipo === 'cena') s += 0.06 * p.q;
      else { cy += 0.25 * p.t; }
      escurece(g, 'fundo', 'radial-gradient(circle at 50% 40%,#0c5a35,#03180c 75%)');
      var ceu = g.grupo('ceu', tudo({ perspective: 1500 }));
      var parede = ceu.grupo('parede', { left: 540, top: 960, width: 0, height: 0,
        transform: 'rotateX(' + 26 * longe + 'deg) rotateY(' + (para.x - de.x) * 11 * longe + 'deg) rotate(' + (p.tipo === 'cena' ? 0 : -8) * (1 - (p.tipo === 'abertura' ? 0 : 0.5)) + 'deg) scale(' + num(s) + ')' });
      var altura = Math.ceil(1200 / (s * (A + FOLGA))) + 1;
      for (var lin = Math.floor(cy) - altura; lin <= Math.ceil(cy) + altura; lin++) {
        for (var col = -1; col <= COLUNAS; col++) {
          var dx = (col - cx) * (L + FOLGA), dy = (lin - cy) * (A + FOLGA);
          if (Math.abs(dx) * s > 540 + L * s / 2 + 140 || Math.abs(dy) * s > 960 + A * s / 2 + 240) continue;
          var minha = lin >= 0 && lin < x.n && ordem[x.vez(lin, 8)] === col, i = minha ? lin : x.cena(lin * 3 + col * 2 + 1);
          var viva = minha && lin === Math.round(pos), luz = viva ? 1 : p.tipo === 'cena' ? mistura(0.34, 0.75, longe) : 0.8;
          parede.media('m' + lin + '_' + col, i, { parado: !viva, x: dx, y: dy, w: L, h: A, borderRadius: 26, luz: luz, background: ESCURO, boxShadow: viva ? '0 0 0 10px ' + NEON + ',0 0 90px rgba(61,255,122,.55)' : '0 0 0 4px rgba(255,255,255,.18)' });
        }
      }
      if (p.tipo !== 'fecho') escurece(g, 'cima', 'linear-gradient(180deg,rgba(1,13,6,.85),rgba(1,13,6,0) 17%,rgba(1,13,6,0) 72%,rgba(1,13,6,.85))');
      if (p.tipo === 'abertura') {
        escurece(g, 'veu', 'radial-gradient(circle at 50% 50%,rgba(1,13,6,.82),rgba(1,13,6,.35) 75%)');
        g.texto('titulo', p.texto, { left: 50, width: 980, top: 960, transform: 'translateY(-50%)', textAlign: 'center', font: '700 ' + cabe(p.texto, 940, 3, 250, 0.58) + 'px Rajdhani', lineHeight: 0.95, textTransform: 'uppercase' },
          function (j, n) { var u = v(p.t, 0.1 + 0.12 * j, 0.5); return { s: mistura(0.3, 1, mola(u)), opacity: c01(u * 3), color: j === n - 1 ? NEON : '#fff' }; });
      } else if (p.tipo === 'fecho') {
        escurece(g, 'veu', 'rgba(1,13,6,' + 0.8 * v(p.t, 0, 0.5) + ')'); fecho(g, p.t - 0.25, {});
      } else if (p.texto) {
        g.texto('frase', p.texto, { left: 90, width: 900, top: 1610, transform: 'translateY(-50%)', textAlign: 'center', font: '700 ' + cabe(p.texto, 860, 2, 120, 0.58) + 'px Rajdhani', lineHeight: 1.02, textTransform: 'uppercase', textShadow: '0 4px 30px #010d06,0 0 12px #010d06' },
          function (j) { var u = v(p.t, 0.4 + 0.07 * j, 0.35); return { x: 0, y: 70 * (1 - forte(u)), opacity: u }; });
      }
      if (p.tipo !== 'fecho') g.logo('logo', { x: 540, y: 180 });
    },

    // ---------- 3D: um carrossel de painéis sobre uma grelha de luz ----------
    tres: function (g, x) {
      var p = x.p, pos = x.posicao(0.6, function (u) { return mola(u); }), giro = 56, raio = 760;
      if (p.tipo === 'abertura') pos = -1 - 3.2 * (1 - forte(v(p.t, 0, 1.9))) - 0.12 * p.t;
      escurece(g, 'fundo', 'linear-gradient(180deg,#010d06 0%,#04301a 52%,#0a7a42 63.5%,#03180c 64%,#010d06 100%)');
      // o chão: linhas que fogem para o horizonte e linhas que se aproximam (sem 3D a sério, que é pesado para o browser)
      var chao = g.grupo('chao', { left: 0, top: 1228, width: W, height: 692, overflow: 'hidden', opacity: num(0.5 + 0.5 * x.b) }), luz3 = '0 0 14px rgba(61,255,122,.8)';
      for (var f = -7; f <= 7; f++) chao.caixa('f' + f, { left: 538, top: -30, width: 4, height: 2600, background: NEON, transformOrigin: '50% 0', transform: 'rotate(' + num(Math.atan(-f * 0.62) * 180 / Math.PI) + 'deg)' });
      for (var l = 0; l < 9; l++) { var perto = l + mod(x.T * 1.3, 1), alt = 700 / Math.max(0.35, 9 - perto); chao.caixa('l' + l, { left: 0, top: num(alt - 78), width: W, height: num(1 + alt / 90), background: NEON, boxShadow: luz3 }); }
      g.caixa('neblina', { left: 0, top: 1080, width: W, height: 330, background: 'radial-gradient(ellipse at 50% 45%,rgba(61,255,122,' + num(0.4 + 0.3 * x.b) + '),transparent 68%)' });
      var cena = g.grupo('cena', tudo({ perspective: 1500, perspectiveOrigin: '50% 42%' }));
      var roda = cena.grupo('roda', { left: 540, top: 800, width: 0, height: 0, transformStyle: 'preserve-3d', transform: 'translateZ(' + num(-raio + 40 * x.b + (p.tipo === 'cena' ? 70 * p.q : 0)) + 'px) rotateX(' + num(-3 + 2 * Math.sin(x.T)) + 'deg)' });
      for (var c = Math.round(pos) - 2; c <= Math.round(pos) + 2; c++) {
        var ang = (c - pos) * giro, frente = Math.max(0, 1 - Math.abs(c - pos));
        if (Math.abs(ang) > 118) continue;
        roda.media('c' + c, x.cena(c), { parado: c !== p.i, x: 0, y: 0, w: 780, h: 1060, antes: 'rotateY(' + num(ang + 5 * Math.sin(x.T * 1.3)) + 'deg) translateZ(' + raio + 'px)', borderRadius: 34, border: '7px solid ' + (frente > 0.5 ? NEON : '#0a7a42'), luz: 0.45 + 0.55 * frente, background: ESCURO,
          boxShadow: '0 0 ' + num(30 + 60 * frente) + 'px rgba(61,255,122,' + num(0.25 + 0.45 * frente) + ')' });
      }
      var fundo = ',0 14px 0 #00381f,0 18px 34px rgba(0,0,0,.8)', relevo = [2, 4, 6, 8, 10, 12].map(function (n) { return '0 ' + n + 'px 0 #007a3a'; }).join(',') + fundo;
      if (p.tipo === 'fecho') { escurece(g, 'veu', 'rgba(1,13,6,' + 0.86 * v(p.t, 0, 0.5) + ')'); fecho(g, p.t - 0.2, { entra: function (u) { return { ry: 90 * (1 - forte(u)), opacity: c01(u * 3) }; } }); return; }
      if (p.texto) {
        var titulo = p.tipo === 'abertura', palco = g.grupo('palco', tudo({ perspective: 1000 }));
        palco.texto('frase', p.texto, { left: 60, width: 960, top: titulo ? 820 : 1540, transform: 'translateY(-50%) rotateY(' + num(13 * Math.sin(x.T * 1.7)) + 'deg) rotateX(12deg)', textAlign: 'center', font: '700 ' + cabe(p.texto, 900, titulo ? 3 : 2, titulo ? 260 : 150, 0.58) + 'px Rajdhani', lineHeight: 0.98, textTransform: 'uppercase', textShadow: relevo },
          function (j) { var u = v(p.t, (titulo ? 0.3 : 0.2) + 0.1 * j, 0.45); return { ry: 100 * (1 - mola(u)), opacity: c01(u * 3) }; });
      }
      g.logo('logo', { x: 540, y: 160 });
    },

    // ---------- Glitch: cassete estragada, cores a fugir, texto de terminal ----------
    glitch: function (g, x) {
      function lamina(g, k) {
        var p = x.parte(k), i = p.i, cor = 'contrast(1.2) saturate(.55) brightness(.92)';
        if (p.tipo === 'abertura') { i = x.cena(Math.max(0, Math.floor(p.t / (x.batida / 2)))); cor += ' brightness(.45)'; }
        // quanto está estragado: muito no corte, um pouco de quatro em quatro batidas
        var perto = Math.min(p.t, k === x.ultima ? 9 : p.d - p.t), mal = Math.max(Math.exp(-11 * Math.max(0, perto)), x.nb % 4 === 2 ? 0.55 * x.b : 0), f = Math.floor(x.T * 15);
        if (p.tipo === 'fecho') { escurece(g, 'preto', '#04120a'); }
        else {
          var fora = 6 + 44 * mal, z = 1.05 + 0.08 * p.q;
          g.media('f', i, cheio({ quadro: 1, s: z, filter: cor }));
          if (mal > 0.05) {
            var rgb = g.grupo('rgb', tudo({ background: '#000' }));
            rgb.media('r', i, cheio({ quadro: 1, dx: -fora, s: z, filter: cor + ' url(#mt-r)', mixBlendMode: 'screen' }));
            rgb.media('c', i, cheio({ quadro: 1, dx: fora, s: z, filter: cor + ' url(#mt-c)', mixBlendMode: 'screen' }));
            for (var j = 0; j < 6; j++) { // tiras fora do sítio
              if (acaso(f * 7 + j) > 0.35 + mal * 0.6) continue;
              var y = Math.floor(acaso(f + j * 13) * 1700), alt = 30 + acaso(f * 3 + j) * 190;
              g.grupo('t' + j, tudo({ clipPath: 'inset(' + num(y) + 'px 0 ' + num(Math.max(0, H - y - alt)) + 'px 0)' })).media('m', i, cheio({ quadro: 1, dx: lado(f + j * 5) * 330 * mal, s: z, filter: cor + (j % 2 ? ' hue-rotate(80deg)' : ' invert(.12)') }));
            }
          }
          gradiente(g, 0.7);
        }
        var u = Math.floor(v(p.t, 0.12, Math.min(0.9, p.d * 0.5)) * (p.texto.length + 1)), cursor = mod(x.T, 0.5) < 0.28 ? '_' : ' ';
        if (p.tipo === 'fecho') { fecho(g, p.t, { entra: function (u) { return { opacity: u > 0.15 ? 1 : 0, dx: 0, x: 540 + lado(f) * 90 * Math.pow(1 - u, 2) }; } }); }
        else if (p.texto) {
          var t = p.tipo === 'abertura', tam = cabe(p.texto, 900, t ? 3 : 3, t ? 250 : 150, 0.42), css = { left: 70, width: 940, font: '400 ' + tam + 'px VT323', lineHeight: 0.92, textTransform: 'uppercase', whiteSpace: 'pre-wrap', color: NEON, textShadow: '0 0 26px rgba(61,255,122,.8),' + num(4 + 16 * mal) + 'px 0 0 rgba(255,0,80,.75),' + num(-4 - 16 * mal) + 'px 0 0 rgba(0,200,255,.75)' };
          css[t ? 'top' : 'bottom'] = t ? 700 : 400;
          g.texto('frase', '', css, null, ['> ' + p.texto.slice(0, u) + cursor]).el.firstChild.style.whiteSpace = 'pre-wrap';
        }
      }
      lamina(g.grupo('l' + x.k, tudo({ overflow: 'hidden' })), x.k);
      escurece(g, 'linhas', 'repeating-linear-gradient(180deg,rgba(0,0,0,.28) 0 4px,transparent 4px 10px)');
      g.caixa('barra', { left: 0, top: num(mod(x.T * 700, 2600) - 400), width: W, height: 260, background: 'linear-gradient(180deg,transparent,rgba(190,255,215,.16),transparent)' });
      g.caixa('grao', { left: -Math.floor(acaso(Math.floor(x.T * 24)) * 256), top: -Math.floor(acaso(Math.floor(x.T * 24) + 9) * 256), width: 1340, height: 2180, backgroundImage: GRAO, opacity: 0.32 });
      var q = Math.floor(x.T * FPS + 0.01), dois = function (n) { return ('0' + n).slice(-2); }, letra = { font: '400 54px VT323', color: '#eafff1', textShadow: '0 0 10px rgba(61,255,122,.7)' };
      if (x.p.tipo !== 'fecho') {
        g.caixa('rec', { left: 70, top: 262, width: 30, height: 30, borderRadius: 15, background: '#ff2b3d', opacity: mod(x.T, 1) < 0.6 ? 1 : 0 });
        g.texto('rect', 'REC', junta({ left: 116, top: 248 }, letra));
        g.texto('tempo', '', junta({ right: 70, top: 248 }, letra), null, ['00:' + dois(Math.floor(q / 1800)) + ':' + dois(Math.floor(q / 30) % 60) + ':' + dois(q % 30)]);
        g.logo('logo', { x: 540 + (x.b > 0.75 ? 14 * lado(x.nb) : 0), y: 160 });
      }
    },

    // ---------- Letras gigantes: cores lisas, uma palavra de cada vez, e a imagem dentro das letras ----------
    letras: function (g, x) {
      var FUNDOS = [[VERDE, '#fff'], [ESCURO, NEON], ['#fff', MARCA], [NEON, ESCURO]];
      function palavra(g, chave, texto, u, cores, y, alto) { // a bater no ecrã
        g.caixa(chave + 'f', tudo({ background: cores[0] }));
        var deitada = texto.length > 9, tam = deitada ? cabe(texto, 1640, 1, 520, 0.5) : cabe(texto, 960, 1, alto || 620, 0.5);
        g.texto(chave, texto, { x: 540, y: y || 960, w: 2000, h: tam * 1.3, textAlign: 'center', font: '400 ' + tam + 'px Anton', lineHeight: 1.3, color: cores[1], textTransform: 'uppercase', whiteSpace: 'nowrap', r: deitada ? -90 : 0, s: mistura(1.7, 1, forte(v(u, 0, 0.5))) + 0.05 * u });
      }
      var p = x.p, ps = palavras(p.texto), base = x.vez(x.k, 4);
      if (p.tipo === 'fecho') { ['#fff', NEON, VERDE, MARCA].forEach(function (cor, j) { g.caixa('c' + j, { x: 540, y: 960, w: 2300, h: 2300, borderRadius: 1150, background: cor, s: forte(v(p.t, 0.07 * j, 0.4)) }); }); fecho(g, p.t - 0.25, {}); return; }
      if (p.tipo === 'abertura') {
        var cd = Math.min(0.42, (p.d - 0.9) / ps.length), j = Math.floor(p.t / cd);
        if (j < ps.length) palavra(g, 'p' + j, ps[j], mod(p.t, cd) / cd, FUNDOS[mod(base + j, 4)]);
        else { // no fim, o título inteiro com as fotos por dentro das letras
          var i = x.cena(Math.floor(p.t / (x.batida / 2)));
          g.media('f' + i, i, cheio({ parado: 1, s: 1.05, filter: 'brightness(.9) saturate(1.4)' }));
          g.texto('mascara', p.texto, { left: 0, top: 0, width: W, height: H, padding: '0 40px', boxSizing: 'border-box', alignContent: 'center', textAlign: 'center', background: '#000', color: '#fff', mixBlendMode: 'multiply', font: '400 ' + cabe(p.texto, 980, 4, 460, 0.47) + 'px Anton', lineHeight: 1.08, textTransform: 'uppercase', isolation: 'auto' });
        }
        return;
      }
      var fala = ps.length ? Math.min(p.d * 0.5, 0.3 * ps.length) : 0, cada = fala / (ps.length || 1);
      if (p.t < fala) { var w = Math.floor(p.t / cada); palavra(g, 'p' + w, ps[w], mod(p.t, cada) / cada, FUNDOS[mod(base + w, 4)]); return; }
      var t = p.t - fala, resto = p.d - fala;
      g.media('f', p.i, cheio({ quadro: 1, s: 1.16 - 0.1 * sai(v(t, 0, resto)) + 0.05 * x.b, filter: 'saturate(1.2) contrast(1.05)' }));
      if (ps.length) { // a imagem aparece primeiro só dentro da última palavra, e a câmara entra por ela
        var a = v(t, 0.22, 0.4), ult = ps[ps.length - 1], tam = cabe(ult, 960, 1, 620, 0.5);
        if (a < 1) g.texto('mascara', ult, { left: 0, top: 0, width: W, height: H, alignContent: 'center', textAlign: 'center', background: '#fff', color: '#000', mixBlendMode: 'screen', font: '400 ' + tam + 'px Anton', lineHeight: 1.3, whiteSpace: 'nowrap', textTransform: 'uppercase', transform: 'scale(' + num(1 + 16 * a * a * a) + ')', opacity: 1 - v(a, 0.55, 0.45) });
        var e = forte(v(t, 0.45, 0.35));
        if (e > 0) g.texto('frase', p.texto, { left: 0, bottom: 330, maxWidth: 940, padding: '14px 40px 14px 70px', background: FUNDOS[base][0], color: FUNDOS[base][1], font: '400 ' + cabe(p.texto, 820, 2, 96, 0.5) + 'px Anton', lineHeight: 1.25, textTransform: 'uppercase', transform: 'translateX(' + num(-1100 * (1 - e)) + 'px)' });
      } else { // sem frase: camadas de cor que abrem em círculo, em diagonal ou em persiana
        [FUNDOS[base][0], NEON, '#fff'].forEach(function (cor, j) {
          var u = v(t, 0.07 * j, 0.42), f = suave(u), jeito = x.vez(p.i, 3);
          if (u >= 1) return;
          var o = tudo({ background: cor });
          if (jeito === 0) o.maskImage = 'radial-gradient(circle at 50% 50%,transparent ' + num(1120 * f) + 'px,#000 ' + num(1120 * f + 1) + 'px)';
          else if (jeito === 1) o.clipPath = 'polygon(' + num(-60 + 220 * f) + '% 0,260% 0,260% 100%,' + num(-120 + 220 * f) + '% 100%)';
          else o.maskImage = 'repeating-linear-gradient(90deg,transparent 0 ' + num(216 * f) + 'px,#000 ' + num(216 * f) + 'px 216px)';
          g.caixa('cor' + (2 - j), o);
        });
      }
      g.logo('logo', { x: 540, y: 180, opacity: v(t, 0.4, 0.3), filter: 'drop-shadow(0 2px 14px rgba(0,0,0,.7))' });
    },

    // ---------- Rolo de filme: película antiga a correr, com grão e luz a entrar ----------
    pelicula: function (g, x) {
      var p = x.p, ALTO = 1230, pos = x.posicao(0.55, rapido), f = Math.floor(x.T * 16), treme = p.tipo === 'fecho' ? 0 : 1;
      escurece(g, 'fundo', '#17110a');
      if (p.tipo === 'abertura') { // a contagem do início dos filmes
        escurece(g, 'papel', 'radial-gradient(circle,#d8cdb4,#a39472)');
        g.caixa('ponteiro', { x: 540, y: 960, w: 2400, h: 2400, background: 'conic-gradient(rgba(30,22,10,.42) ' + num(360 * mod(p.t, 1.25) / 1.25) + 'deg,transparent 0)' });
        g.caixa('h', { left: 0, top: 957, width: W, height: 6, background: '#2a2012' }); g.caixa('v', { left: 537, top: 0, width: 6, height: H, background: '#2a2012' });
        [880, 780].forEach(function (d, j) { g.caixa('o' + j, { x: 540, y: 960, w: d, h: d, borderRadius: d / 2, border: '10px solid #f6efdc', boxSizing: 'border-box' }); });
        g.texto('titulo', p.texto, { left: 90, width: 900, top: 960, transform: 'translateY(-50%)', textAlign: 'center', font: 'italic 700 ' + cabe(p.texto, 760, 3, 210, 0.5) + 'px "Playfair Display"', lineHeight: 1.02, color: '#1b140a', opacity: v(p.t, 0.2, 0.25) });
      } else {
        var fita = g.grupo('fita', { left: 540, top: 960, width: 0, height: 0, transform: 'rotate(-5deg) translate(' + num(lado(f) * 3 * treme) + 'px,' + num(lado(f + 50) * 5 * treme) + 'px) scale(' + num(1.03 + 0.05 * p.q) + ')' });
        for (var c = Math.floor(pos) - 1; c <= Math.ceil(pos) + 1; c++) {
          var y = (c - pos) * ALTO, tira = fita.grupo('t' + c, { x: 0, y: y, w: 1130, h: ALTO + 2, background: furos('#e9dcbd') + ' 12px 0/64px 123px repeat-y,' + furos('#e9dcbd') + ' 1054px 0/64px 123px repeat-y,#0d0905' });
          var branca = c < 0 || c >= x.n;
          if (branca) tira.caixa('b', { x: 565, y: ALTO / 2, w: 940, h: 1150, borderRadius: 16, background: 'linear-gradient(160deg,#3a2c16,#1d150a)' });
          else tira.media('m', c, { parado: c !== p.i, x: 565, y: ALTO / 2, w: 940, h: 1150, borderRadius: 16, zoom: 1.03 + 0.06 * p.q, filter: 'sepia(.5) contrast(1.12) saturate(.95) brightness(' + num(0.96 + 0.08 * acaso(f)) + ')' });
        }
      }
      // a luz que entra na máquina e o grão
      var l = x.T * 0.55 + x.variacao;
      g.caixa('luz', tudo({ background: 'radial-gradient(ellipse at ' + num(50 + 62 * Math.sin(l)) + '% ' + num(40 + 45 * Math.cos(l * 1.4)) + '%,rgba(255,128,30,.75),rgba(255,60,10,.28) 28%,transparent 56%)', mixBlendMode: 'screen', opacity: num(0.55 + 0.45 * Math.max(x.b, Math.abs(pos - Math.round(pos)) * 2)) }));
      if (p.tipo === 'fecho') { escurece(g, 'veu', 'rgba(16,10,4,' + 0.78 * v(p.t, 0, 0.6) + ')'); fecho(g, p.t - 0.3, { lema: '#ffd9a0', entra: function (u) { return { opacity: suave(u) }; } }); }
      if (p.tipo === 'cena' && p.texto) {
        g.caixa('baixo', tudo({ background: 'linear-gradient(180deg,transparent 58%,rgba(12,7,2,.86) 82%)' }));
        g.texto('frase', p.texto, { left: 90, width: 900, top: 1470, transform: 'translateY(-50%)', textAlign: 'center', font: 'italic 700 ' + cabe(p.texto, 860, 2, 124, 0.5) + 'px "Playfair Display"', lineHeight: 1.08, color: '#ffeccb', textShadow: '0 4px 26px #000' }, function (j) { var u = v(p.t, 0.3 + 0.09 * j, 0.4); return { opacity: suave(u) }; });
      }
      g.caixa('grao', { left: -Math.floor(acaso(f) * 256), top: -Math.floor(acaso(f + 9) * 256), width: 1340, height: 2180, backgroundImage: GRAO, opacity: 0.3 });
      for (var r = 0; r < 2; r++) if (acaso(f * 3 + r) > 0.45) g.caixa('risco' + r, { left: num(acaso(f + r * 31) * W), top: 0, width: 3, height: H, background: 'rgba(255,245,220,.4)' });
      if (p.tipo !== 'fecho') g.logo('logo', { x: 540, y: 170, filter: 'drop-shadow(0 2px 12px rgba(0,0,0,.9))' });
    },

    // ---------- Fotos na mesa: fotografias impressas que caem umas por cima das outras ----------
    album: function (g, x) {
      var p = x.p, i = p.tipo === 'fecho' ? x.n : p.i;
      escurece(g, 'mesa', 'repeating-linear-gradient(91deg,rgba(120,84,40,.10) 0 3px,transparent 3px 46px,rgba(120,84,40,.07) 46px 50px,transparent 50px 118px),radial-gradient(circle at 45% 38%,#f3e8d3,#d6bf98 85%)');
      function foto(g, chave, c, t, o) {
        var item = o.item, u = v(t, 0, 0.3), cai = 1 - Math.pow(1 - u, 2), alto = o.alto, lg = o.lg;
        if (t < 0) return;
        var f = g.grupo(chave, { x: o.x, y: o.y - 160 * (1 - cai), w: lg + 60, h: alto + 60 + o.margem, r: o.r + 16 * (1 - cai) * (o.r > 0 ? 1 : -1), s: mistura(1.9, 1, cai) * (o.s || 1), opacity: c01(u * 5), background: '#fffdf8', borderRadius: 6, boxShadow: '0 ' + num(mistura(150, 14, cai)) + 'px ' + num(mistura(150, 34, cai)) + 'px rgba(70,42,10,' + num(mistura(0.18, 0.42, cai)) + ')' });
        f.media('m', c, { parado: !o.viva, left: 30, top: 30, width: lg, height: alto, zoom: 1.02 });
        if (o.texto) f.texto('l', o.texto, { left: 30, width: lg, top: alto + 30 + o.margem / 2 + 4, transform: 'translateY(-50%) rotate(-1.5deg)', textAlign: 'center', font: '700 ' + cabe(o.texto, lg - 20, 2, 112, 0.41) + 'px Caveat', lineHeight: 0.92, color: '#123d27' },
          function (j) { return { opacity: v(t, 0.35 + 0.08 * j, 0.15) }; });
        if (o.fita) f.caixa('fita', { x: lg / 2 + 30, y: 4, w: 230, h: 62, r: -3, background: 'rgba(0,177,71,.72)', opacity: v(t, 0.32, 0.08) });
      }
      var mesa = g.grupo('mesa2', tudo({ transform: 'scale(' + num(1.02 + 0.03 * p.q + 0.02 * Math.exp(-9 * Math.max(0, p.t - 0.28)) * (p.t > 0.28 ? 1 : 0)) + ') rotate(' + num(0.8 * Math.sin(x.T * 0.7)) + 'deg)' }));
      if (p.tipo === 'abertura') {
        [[230, 420, -13], [850, 520, 10], [250, 1480, 9], [830, 1560, -8], [540, 330, 4], [560, 1650, 3]].forEach(function (s, j) { foto(mesa, 'a' + j, x.cena(j), p.t - 0.12 * j, { x: s[0], y: s[1], r: s[2], lg: 470, alto: 520, margem: 70 }); });
        var u = mola(v(p.t, 0.55, 0.4));
        if (p.t > 0.55) {
          var cartao = mesa.grupo('cartao', { x: 540, y: 960, w: 900, h: 470, r: -3, s: u, background: MARCA, borderRadius: 10, boxShadow: '0 24px 60px rgba(70,42,10,.5)' });
          cartao.texto('t', p.texto, { left: 40, width: 820, top: 235, transform: 'translateY(-50%)', textAlign: 'center', font: '700 ' + cabe(p.texto, 800, 2, 240, 0.4) + 'px Caveat', lineHeight: 0.9, color: '#fff' });
        }
        return;
      }
      for (var c = Math.max(0, i - 4); c <= Math.min(i, x.n - 1); c++) {
        var parte = x.parte(x.k - (i - c)), razao = M_razao(c), deitada = razao > 1.05, texto = parte.texto;
        var lg = deitada ? 860 : 720, alto = Math.round(Math.min(960, Math.max(560, lg / razao)));
        foto(mesa, 'c' + c, c, parte.t, { viva: c === p.i, x: 540 + lado(c + 3 + x.variacao) * 70, y: 1000 + lado(c + 40 + x.variacao) * 70, r: lado(c + 17 + x.variacao) * 9, lg: lg, alto: alto, margem: texto ? 210 : 110, texto: texto, fita: acaso(c + x.variacao) > 0.4 });
      }
      if (p.tipo === 'fecho') {
        var e = mola(v(p.t, 0.05, 0.4)), fim = mesa.grupo('fim', { x: 540, y: 960, w: 940, h: 760, r: 2 * (1 - e), s: Math.max(0, e), background: '#fffdf8', borderRadius: 12, boxShadow: '0 30px 80px rgba(70,42,10,.5)' });
        fecho(fim.grupo('d', { left: -70, top: -580, width: 0, height: 0 }), p.t - 0.2, { claro: true, lema: VERDE });
      } else g.logo('logo', { x: 540, y: 140, claro: true });
    },

    // ---------- Revista: páginas claras, com composições diferentes e letras enormes ----------
    revista: function (g, x) {
      function pagina(g, k) {
        var p = x.parte(k), i = p.i, a = forte(v(p.t, 0.1, 0.6)), z = 1.12 - 0.1 * p.q, anton = function (t, l, n, m) { return '400 ' + cabe(t, l, n, m, 0.49) + 'px Anton'; };
        var sobe = function (j) { var u = forte(v(p.t, 0.22 + 0.08 * j, 0.4)); return { x: 0, y: 90 * (1 - u), opacity: c01(u * 1.5) }; };
        if (p.tipo === 'fecho') { escurece(g, 'f', VERDE); g.caixa('c', { x: 540, y: 960, w: 1500, h: 1500, borderRadius: 750, background: MARCA, s: a }); fecho(g, p.t - 0.15, { lema: '#fff', entra: function (u) { return { opacity: suave(u) }; } }); return; }
        escurece(g, 'papel', CREME);
        if (p.tipo === 'abertura') { // a capa
          g.media('f', 0, { parado: 1, x: 540, y: 1235, w: 900, h: 1250 * a, zoom: z });
          g.caixa('b', { left: 0, top: 560, width: 250, height: 900 * a, background: VERDE, mixBlendMode: 'multiply' });
          g.texto('t', p.texto, { left: 60, width: 960, top: 300, font: anton(p.texto, 940, 2, 400), lineHeight: 1.06, textTransform: 'uppercase', color: MARCA }, function (j) { return junta(sobe(j), { background: CREME, padding: '0 .1em' }); });
          g.logo('logo', { x: 540, y: 180, w: 300, claro: true });
          return;
        }
        var numero = ('0' + (i + 1)).slice(-2), jeito = x.vez(i, 4), t = p.texto;
        var folio = function (cor, y) { g.texto('folio', numero + ' / ' + ('0' + x.n).slice(-2), { right: 70, top: y, font: '700 44px Rajdhani', color: cor }); };
        if (jeito === 0) { // foto à direita, barra verde com o número
          g.caixa('b', { left: 0, top: 0, width: 330, height: H * a, background: VERDE });
          g.texto('n', '', { left: 26, top: 330, font: '400 220px Anton', lineHeight: 1.1, color: '#fff', transform: 'translateY(' + num(-60 * p.q) + 'px)' }, null, [numero]);
          g.media('f', i, { x: 640 + 500 * (1 - a), y: 900, w: 800, h: 1180, zoom: z });
          if (t) g.texto('t', t, { left: 60, width: 960, bottom: 260, font: anton(t, 940, 2, 230), lineHeight: 1.08, textTransform: 'uppercase', color: ESCURO, textShadow: '0 0 0 ' + CREME }, function (j) { return junta(sobe(j), { background: CREME, padding: '0 .12em' }); });
        } else if (jeito === 1) { // círculo
          g.caixa('b', { left: 0, top: 960, width: W, height: 960, background: MARCA, transformOrigin: '50% 100%', transform: 'scaleY(' + num(a) + ')' });
          g.media('f', i, { x: 540, y: 880, w: 940, h: 940, borderRadius: 470, s: a, zoom: z, border: '16px solid ' + NEON, boxSizing: 'border-box' });
          if (t) g.texto('t', t, { left: 80, width: 920, top: 1590, transform: 'translateY(-50%)', textAlign: 'center', font: 'italic 700 ' + cabe(t, 880, 2, 130, 0.5) + 'px "Playfair Display"', lineHeight: 1.1, color: '#fff' }, sobe);
        } else if (jeito === 2) { // duas fotos sobrepostas
          g.media('f', i, { x: 430 - 300 * (1 - a), y: 800, w: 740, h: 1080, zoom: z });
          g.caixa('q', { x: 800, y: 1290, w: 500, h: 620, background: VERDE, s: a });
          g.media('f2', x.cena(i + 1), { parado: 1, x: 780, y: 1260 + 300 * (1 - forte(v(p.t, 0.2, 0.6))), w: 460, h: 580, zoom: z, border: '14px solid ' + CREME, boxSizing: 'border-box' });
          if (t) g.texto('t', t, { left: 60, width: 960, bottom: 170, font: anton(t, 940, 2, 150), lineHeight: 1.12, textTransform: 'uppercase', color: MARCA }, sobe);
        } else { // página inteira com margem e o texto em coluna, de lado
          g.media('f', i, { x: 600, y: 900, w: 860, h: 1360 * a, zoom: z });
          g.texto('lado', 'NEXUS IT SOLUTIONS', { x: 92, y: 960, w: 1500, h: 90, r: -90, textAlign: 'center', font: '700 76px Rajdhani', letterSpacing: 16, color: VERDE, opacity: a });
          if (t) { g.caixa('b', { left: 170, bottom: 230, width: 910, height: 300 * a, background: NEON }); g.texto('t', t, { left: 210, width: 830, bottom: 380, transform: 'translateY(50%)', font: anton(t, 810, 2, 170), lineHeight: 1.1, textTransform: 'uppercase', color: ESCURO }, sobe); }
        }
        folio(jeito === 1 ? '#fff' : MARCA, 1800);
        g.logo('logo', { x: jeito === 0 ? 700 : 540, y: 170, w: 230, claro: true });
      }
      var p = x.p, u = x.k > 0 ? forte(v(p.t, 0, 0.5)) : 1;
      // a página nova sobe por cima da anterior, que recua
      if (u < 1) { pagina(g.grupo('p' + (x.k - 1), tudo({ overflow: 'hidden', transform: 'translateY(' + num(-500 * u) + 'px)', filter: 'brightness(' + num(1 - 0.5 * u) + ')' })), x.k - 1); }
      pagina(g.grupo('p' + x.k, tudo({ overflow: 'hidden', transform: 'translateY(' + num(H * (1 - u)) + 'px)', boxShadow: '0 0 80px rgba(0,0,0,.5)' })), x.k);
    },

    // ---------- No telemóvel: as imagens passam no ecrã de um telemóvel ----------
    telemovel: function (g, x) {
      var p = x.p, pos = x.posicao(0.42, rapido), LT = 640, AT = 1300, abre = p.tipo === 'abertura', t = p.t;
      escurece(g, 'fundo', 'linear-gradient(165deg,#dff7e6 0%,#7fe3a2 48%,#00a344 100%)');
      [[180, 420, 520, 0.6], [930, 1080, 640, 0.45], [260, 1660, 420, 0.8]].forEach(function (b, j) { g.caixa('b' + j, { x: b[0] + 60 * Math.sin(x.T * b[3] + j), y: b[1] + 80 * Math.cos(x.T * b[3]), w: b[2], h: b[2], borderRadius: b[2] / 2, background: 'rgba(255,255,255,.32)' }); });
      var palco = g.grupo('palco', tudo({ perspective: 1700 })), chega = abre ? mola(v(t, 0.15, 0.7)) : 1, foge = p.tipo === 'fecho' ? forte(v(t, 0, 0.5)) : 0;
      var tel = palco.grupo('tel', { x: 540, y: (abre ? 1340 : 900) + 1500 * (1 - chega) - 1900 * foge + (abre ? 0 : 440 * (x.parte(0).tipo === 'abertura' && x.k === 1 ? 1 - forte(v(t, 0, 0.5)) : 0)), w: LT, h: AT, ry: 17 * Math.sin(pos * 2.2 + 0.6 + x.T * 0.35), rx: 5 * Math.cos(x.T * 0.8), r: 3 * Math.sin(pos * 1.7), s: 1.02 + 0.025 * x.b,
        background: '#0b0f0d', borderRadius: 92, boxShadow: '0 0 0 5px #35443b,0 70px 120px rgba(0,50,22,.5)' });
      var ecra = tel.grupo('ecra', { left: 22, top: 22, width: LT - 44, height: AT - 44, borderRadius: 72, overflow: 'hidden', background: '#000' }), ae = AT - 44, le = LT - 44;
      for (var c = Math.floor(pos); c <= Math.ceil(pos); c++) {
        var im = ecra.grupo('i' + c, { left: 0, top: 0, width: le, height: ae, transform: 'translateY(' + num((c - pos) * ae) + 'px)', background: MARCA });
        im.media('m', x.cena(c), { parado: c !== p.i, x: le / 2, y: ae / 2, w: le, h: ae + 2, zoom: 1.02 + 0.06 * p.q });
        im.caixa('s', { left: 0, top: 0, width: le, height: ae, background: 'linear-gradient(180deg,rgba(0,0,0,.35),transparent 18%,transparent 70%,rgba(0,0,0,.6))' });
      }
      // a interface: conta, botões e barra
      ecra.caixa('foto', { left: 28, bottom: 84, width: 62, height: 62, borderRadius: 31, background: VERDE, border: '3px solid #fff', boxSizing: 'border-box' });
      ecra.texto('n', '', { left: 28, bottom: 84, width: 62, textAlign: 'center', font: '700 40px Rajdhani', lineHeight: '62px' }, null, ['N']);
      ecra.texto('conta', 'nexus.solutions', { left: 104, bottom: 94, font: '700 34px Rajdhani', textShadow: '0 2px 8px rgba(0,0,0,.6)' });
      var gosto = p.tipo === 'cena' && t > Math.min(0.75, p.d * 0.45), tg = t - Math.min(0.75, p.d * 0.45);
      ecra.caixa('gosto', { x: le - 56, y: ae - 420, w: 62, h: 62, s: gosto ? 1 + 0.5 * Math.exp(-8 * tg) : 1, background: gosto ? '#ff3355' : '#fff', maskImage: CORACAO, maskSize: '100% 100%' });
      [0, 1].forEach(function (j) { ecra.caixa('bt' + j, { x: le - 56, y: ae - 315 + 95 * j, w: 50, h: 50, borderRadius: j ? 12 : 25, border: '6px solid #fff', boxSizing: 'border-box' }); });
      ecra.caixa('ilha', { x: le / 2, y: 38, w: 170, h: 46, borderRadius: 23, background: '#000' });
      if (gosto && tg < 0.9) ecra.caixa('grande', { x: le / 2, y: ae * 0.45, w: 260, h: 260, s: tg < 0.25 ? Math.max(0, mola(tg / 0.25)) : 1 + 0.15 * (tg - 0.25), opacity: 1 - v(tg, 0.55, 0.3), background: '#ff3355', maskImage: CORACAO, maskSize: '100% 100%' });
      if (gosto) for (var h = 0; h < 7; h++) { var th = tg - 0.08 * h; if (th > 0 && th < 1.3) g.caixa('co' + h, { x: 800 + lado(h + x.k) * 130 + 40 * Math.sin(th * 6 + h), y: 1080 - 720 * th, w: 70 + 40 * acaso(h), h: 70 + 40 * acaso(h), r: lado(h) * 25, opacity: c01(2.6 - 2 * th) * c01(th * 8), background: h % 2 ? '#ff3355' : MARCA, maskImage: CORACAO, maskSize: '100% 100%' }); }
      if (abre) g.texto('titulo', p.texto, { left: 60, width: 960, top: 400, transform: 'translateY(-50%)', textAlign: 'center', font: '700 ' + cabe(p.texto, 940, 2, 210, 0.57) + 'px Rajdhani', lineHeight: 0.92, color: MARCA, textTransform: 'uppercase' }, function (j) { var u = v(t, 0.1 + 0.1 * j, 0.4); return { s: Math.max(0, mola(u)), opacity: c01(u * 4) }; });
      else if (p.texto && p.tipo === 'cena') { // o balão de mensagem
        var e = Math.max(0, mola(v(t, 0.25, 0.4))), dir = p.i % 2, balao = g.grupo('balao', { left: dir ? 'auto' : 60, right: dir ? 60 : 'auto', bottom: 190, maxWidth: 900, padding: '26px 44px 30px', boxSizing: 'border-box', background: dir ? MARCA : '#fff', borderRadius: dir ? '48px 48px 10px 48px' : '48px 48px 48px 10px', transformOrigin: dir ? '100% 100%' : '0 100%', transform: 'scale(' + num(e) + ')', boxShadow: '0 24px 50px rgba(0,60,25,.35)' });
        var tx = balao.texto('t', p.texto, { font: '700 ' + cabe(p.texto, 800, 2, 96, 0.56) + 'px Rajdhani', lineHeight: 1.04, color: dir ? '#fff' : MARCA });
        tx.el.style.position = 'relative';
      }
      if (p.tipo === 'fecho') { g.caixa('f', { x: 540, y: 960, w: 2400, h: 2400, borderRadius: 1200, background: MARCA, s: forte(v(t, 0.1, 0.5)) }); fecho(g, t - 0.35, {}); } else if (!abre) g.logo('logo', { x: 540, y: 95, w: 230, claro: true });
      else g.logo('logo', { x: 540, y: 130, claro: true });
    },

    // ---------- Cinema: barras pretas, tudo devagar ----------
    cinema: function (g, x) {
      function lamina(g, k) {
        var p = x.parte(k), m = x.vez(k, 4), u = p.t / p.d;
        if (p.tipo === 'cena') {
          g.media('f', p.i, cheio({ quadro: 1, dx: m === 2 ? 60 - 120 * u : 0, dy: m === 3 ? 50 - 100 * u : 0, s: m === 0 ? 1.04 + 0.16 * u : m === 1 ? 1.22 - 0.16 * u : 1.15, filter: 'contrast(1.12) saturate(.7) brightness(.95) sepia(.12)' }));
          escurece(g, 'tom', 'linear-gradient(180deg,rgba(0,60,50,.25),transparent 45%,rgba(0,0,0,.72) 78%),radial-gradient(ellipse at 50% 45%,transparent 40%,rgba(0,0,0,.6) 100%)');
        } else escurece(g, 'tom', 'radial-gradient(ellipse at 50% 46%,#123524 0%,#040a07 60%,#000 100%)');
        if (p.tipo === 'fecho') fecho(g, p.t - 0.3, { lema: '#cfe8d8', entra: function (u) { return { opacity: suave(u), s: 0.96 + 0.04 * u }; } });
        else if (p.texto) {
          var t = p.tipo === 'abertura', letras = p.texto.length;
          g.texto('frase', p.texto, { left: 90, width: 900, top: t ? 960 : 1430, transform: 'translateY(-50%) scale(' + num(1 + 0.05 * u) + ')', textAlign: 'center', font: 'italic 700 ' + cabe(p.texto, 860, 2, t ? 170 : 96, 0.5) + 'px "Playfair Display"', lineHeight: 1.14, letterSpacing: 2, textShadow: '0 3px 30px #000' },
            function (j, n) { var w = v(p.t, 0.35 + Math.min(0.18, 0.9 / n) * j, 0.6); return { opacity: suave(w), filter: w < 1 ? 'blur(' + num(12 * (1 - w)) + 'px)' : 'none' }; });
        }
      }
      var c = x.corte(0.32);
      if (!c) lamina(g.grupo('l' + x.k, tudo({ overflow: 'hidden' })), x.k);
      else { // passa pelo preto
        lamina(g.grupo('l' + (c.u < 0.5 ? c.a : c.b), tudo({ overflow: 'hidden' })), c.u < 0.5 ? c.a : c.b);
        g.caixa('preto', tudo({ background: '#000', opacity: num(suave(1 - Math.abs(2 * c.u - 1))) }));
        g.caixa('raio', { x: num(-400 + 1900 * c.u), y: 860, w: 1500, h: 10, borderRadius: 5, background: 'linear-gradient(90deg,transparent,rgba(120,255,190,.95),transparent)', boxShadow: '0 0 70px 16px rgba(61,255,150,.45)', opacity: num(Math.sin(Math.PI * c.u)) });
      }
      for (var j = 0; j < 14; j++) { // pó no ar
        var tam = 6 + 22 * acaso(j); g.caixa('po' + j, { x: num(mod(acaso(j + 20) * W + 30 * Math.sin(x.T * 0.5 + j) + x.T * 12 * lado(j), W)), y: num(mod(acaso(j + 60) * H - x.T * (16 + 30 * acaso(j + 5)), H)), w: tam, h: tam, borderRadius: tam / 2, background: 'rgba(210,255,228,.8)', opacity: num(0.12 + 0.2 * acaso(j + 9)), filter: 'blur(' + Math.round(tam / 7) + 'px)' });
      }
      g.caixa('cima', { left: 0, top: 0, width: W, height: 230, background: '#000' }); g.caixa('baixo', { left: 0, bottom: 0, width: W, height: 270, background: '#000' });
      if (x.p.tipo !== 'fecho') g.logo('logo', { x: 540, y: 150, w: 210 });
    },
  };

  var M_razao = function () { return 1; }; // a forma de cada foto; quem usa o motor diz qual é

  /* No servidor: a folha número n, com colunas × linhas quadros seguidos do vídeo (App\Services\MontagemVideo::desenhar). */
  function folha(F, n, colunas, linhas) {
    var fps = FPS, partes = {};
    F.linha.partes.forEach(function (p) { if (p.tipo === 'cena') partes[p.cena] = p; });
    var opcoes = {
      foto: function (i) { return F.cenas[i].foto; }, capa: function (i) { return F.cenas[i].foto; },
      vivo: function (i, T) { var v = F.cenas[i].video, t = T - partes[i].de / fps; return !!v && v.quantos > 0 && t >= v.inicio - 0.6 && t < v.inicio + v.quantos / fps + 0.6; },
      quadro: function () { return document.createElement('img'); },
      poeQuadro: function (img, i, t) {
        var v = F.cenas[i].video, k = Math.min(v.quantos, Math.max(1, Math.floor((t - v.inicio) * fps + 0.01) + 1));
        img.decoding = 'sync'; img.src = v.nome + ('0000' + k).slice(-5) + '.jpeg';
      },
    };
    for (var j = 0; j < colunas * linhas; j++) {
      var q = n * colunas * linhas + j;
      if (q >= F.linha.total) break;
      var tela = document.body.appendChild(document.createElement('div'));
      var motor = window.MontagemMotor.novo(tela, { logo: F.logo, autocolantes: F.autocolantes }, F.itens, opcoes);
      tela.style.left = j % colunas * W + 'px'; tela.style.top = Math.floor(j / colunas) * H + 'px';
      motor.prepara(F.montagem, F.linha);
      motor.quadro(q / fps);
    }
  }

  window.MontagemMotor = {
    linha: linha, estilos: Object.keys(ESTILOS), folha: folha,
    novo: function (tela, M, itens, opcoes) {
      var motor = Motor(tela, M, itens, opcoes), cenas = [];
      return {
        prepara: function (d, fita) { cenas = d.cenas; motor.prepara(d, fita); },
        quadro: function (T) { M_razao = function (i) { return itens[cenas[i].id].razao || 1; }; return motor.quadro(T); },
      };
    },
  };
})();
