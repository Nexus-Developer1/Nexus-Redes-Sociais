/* O ensaio das montagens no editor: mostra os mesmos cortes, movimentos e transições do vídeo final. As contas são as de
   App\Support\LinhaMontagem e App\Services\MontagemVideo, com as tabelas que vêm do servidor: mudar lá é mudar aqui. */
(function () {
  'use strict';
  var FPS = 30, L = 1080, A = 1920, RAJADA = 0.3;
  function mod(a, b) { return ((a % b) + b) % b; }
  // LinhaMontagem::vez: a variação ("Baralhar efeitos") muda a ordem dos efeitos do estilo
  function vez(i, n, variacao) { var k = (i + Math.floor(variacao / 2)) % n; return variacao % 2 ? n - 1 - k : k; }
  function palavras(t) { return t.trim() ? t.trim().split(/\s+/) : []; }

  // ---------- a linha do tempo (LinhaMontagem::fazer) ----------
  function linha(M, d, itens, ritmo) {
    var estilo = M.estilos[d.estilo], batida = ritmo && ritmo.bpm ? 60 / ritmo.bpm : null, partes = [], t = 0;
    function um(lista, i) { return lista[vez(i, lista.length, d.variacao || 0)]; }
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
      partes.push({ tipo: 'cena', cena: i, de: de, ate: Math.round(t * FPS), movimento: um(estilo.movimentos, i) });
    });
    if (d.fecho) { var f = Math.round(t * FPS); t += M.fecho; partes.push({ tipo: 'fecho', de: f, ate: Math.round(t * FPS) }); }
    partes.forEach(function (p, k) {
      p.entra = p.de; p.sai = p.ate; p.transicao = null;
      if (!k) return;
      var antes = partes[k - 1];
      p.transicao = antes.tipo === 'abertura' ? estilo.primeira : um(estilo.transicoes, k - 1);
      var meia = Math.min(Math.floor(M.transicoes[p.transicao] / 2), Math.max(1, Math.floor(Math.min(p.ate - p.de, antes.ate - antes.de) / 4)));
      p.entra -= meia; antes.sai += meia;
    });
    var musica = (ritmo ? ritmo.forte : 0) - compasso;
    while (musica < 0) musica = batida ? musica + 4 * batida : 0;
    return { partes: partes, total: partes.length ? partes[partes.length - 1].ate : 0, batida: batida, compasso: compasso, musica: musica };
  }

  function blocos(texto, maximo) {
    var p = palavras(texto), k = Math.min(maximo, p.length), r = [];
    for (var j = 0; j < k; j++) r.push(p.slice(Math.round(j * p.length / k), Math.round((j + 1) * p.length / k)).join(' '));
    return r;
  }
  function tamanho(t) { return t.length <= 20 ? 'grande' : t.length <= 45 ? 'media' : 'pequena'; }

  // ---------- o palco ----------
  function Ensaio(palco, M, itens) {
    var tela = palco.querySelector('.mt-tela'), logo = tela.querySelector('.mt-logotipo'), faixa = tela.querySelector('.faixa'), clarao = tela.querySelector('.mt-clarao');
    var fita = null, dados = null, estilo = null, camadas = {}, relogio = null, musica = new Audio();

    function escala() { tela.style.transform = 'scale(' + palco.clientWidth / L + ')'; }
    new ResizeObserver(escala).observe(palco);
    escala();

    function div(classe, pai) { var e = document.createElement('div'); e.className = classe.indexOf('tela') ? classe : classe + ' e-' + dados.estilo; if (pai) pai.appendChild(e); return e; }
    function imagem(url, pai) { var i = document.createElement('img'); i.src = url; i.alt = ''; i.draggable = false; pai.appendChild(i); return i; }
    function filme(item, pai) {
      var v = document.createElement('video');
      v.src = item.url; v.muted = true; v.playsInline = true; v.preload = 'auto';
      pai.appendChild(v);
      return v;
    }
    // Uma tela por bocado de frase, para cada um entrar por sua vez (como no servidor)
    function frases(texto, classe, raiz) {
      var bs = blocos(texto, estilo.blocos);
      return bs.map(function (_, j) {
        var t = div('tela mt-cheia ' + classe, raiz), p = document.createElement('p');
        p.className = 'frase ' + tamanho(texto);
        bs.forEach(function (b, k) {
          if (k) p.appendChild(document.createTextNode(' '));
          var s = document.createElement('span');
          s.className = (k === j ? '' : 'outro ') + (k && k === bs.length - 1 ? 'realce' : '');
          s.textContent = b;
          p.appendChild(s);
        });
        t.appendChild(p);
        return t;
      });
    }

    function faz(k) {
      var p = fita.partes[k], c = { raiz: div('mt-camada'), textos: [], video: null };
      c.raiz.style.zIndex = k + 1;
      var base = c.base = div('mt-cheia mt-move', c.raiz), cor = 'contrast(' + estilo.cor[0] + ') saturate(' + estilo.cor[1] + ')';
      if (p.tipo === 'cena') {
        var cena = dados.cenas[p.cena], item = itens[cena.id];
        base.style.filter = cor;
        c.inteiro = estilo.moldura || cena.enquadramento === 'inteiro';
        if (c.inteiro) {
          imagem(item.video ? item.miniatura : item.url, div('tela mt-cheia foto fundo', base));
          var forma = 'tela mt-cheia moldura' + (item.video ? ' filme' : '') + (item.razao < 0.8 ? ' alta' : '') + (p.cena % 2 ? ' par' : '');
          if (item.video) c.video = filme(item, div(forma, base));
          else { c.moldura = div(forma + ' mt-move', c.raiz); c.moldura.style.filter = cor; imagem(item.url, c.moldura); }
        } else {
          var f = div('tela mt-cheia foto ' + cena.enquadramento, base);
          if (item.video) c.video = filme(item, f); else imagem(item.url, f);
        }
        var sombra = div('tela mt-cheia', c.raiz), s = document.createElement('i');
        s.className = 'sombra'; sombra.appendChild(s);
        if (cena.texto.trim()) c.textos = frases(cena.texto, '', c.raiz);
      } else if (p.tipo === 'abertura') {
        var vistas = {};
        var fotos = estilo.abertura === 'cartao' ? [] : dados.cenas.filter(function (x) { var novo = !vistas[x.id]; vistas[x.id] = true; return novo; }).slice(0, 6)
          .map(function (x) { return itens[x.id].video ? itens[x.id].miniatura : itens[x.id].url; });
        if (!fotos.length) div('tela mt-cheia cartao', base);
        else {
          base.style.filter = cor;
          if (estilo.abertura === 'rajada') c.rajada = fotos.map(function (url) { var r = div('tela mt-cheia rajada', base); imagem(url, r); return r; });
          else {
            if (fotos.length === 5) fotos.push(fotos[0]);
            c.mosaico = div('tela mt-cheia rajada mosaico' + (fotos.length > 3 ? ' duas' : ''), base);
            fotos.forEach(function (url) { imagem(url, c.mosaico); });
          }
        }
        c.textos = frases(dados.abertura, 'titulo', c.raiz);
      } else {
        div('tela mt-cheia cartao', base);
        c.textos = [0, 1, 2].map(function (j) {
          var t = div('tela mt-cheia fim', c.raiz);
          if (j === 0) t.appendChild(logo.querySelector('.logo').cloneNode(true));
          else { var x = document.createElement('p'); x.className = j === 1 ? 'lema' : 'site'; x.textContent = j === 1 ? 'We make IT for you' : 'nexus-solutions.pt'; t.appendChild(x); }
          return t;
        });
      }
      tela.insertBefore(c.raiz, logo);
      return camadas[k] = c;
    }
    function tira(k) { if (camadas[k].video) { camadas[k].video.pause(); camadas[k].video.removeAttribute('src'); } camadas[k].raiz.remove(); delete camadas[k]; }
    function limpa() { Object.keys(camadas).forEach(tira); }

    // zoompan do ffmpeg: aproxima z vezes e mostra a parte x, y (de 0 a 1)
    function aproxima(e, z, x, y) { e.style.transform = 'translate(' + -(z - 1) * L * x + 'px,' + -(z - 1) * A * y + 'px) scale(' + z + ')'; }

    function pinta(k, T, corre) {
      var p = fita.partes[k], c = camadas[k] || faz(k);
      var t = T - p.entra / FPS, dura = (p.sai - p.entra) / FPS, q = t / dura, margem = (p.de - p.entra) / FPS;
      var pulso = fita.batida ? estilo.pulso * Math.exp(-6 * mod(T - fita.compasso, fita.batida)) : 0;
      var empurra = estilo.entrada * Math.exp(-8 * t), cena = p.tipo === 'cena' ? dados.cenas[p.cena] : null;
      if (c.mosaico) aproxima(c.base, 1.25 - 0.2 * q, 0.5, 0.5);
      else if (c.rajada) {
        var qual = Math.floor(t / RAJADA) % c.rajada.length;
        c.rajada.forEach(function (r, j) { r.style.visibility = j === qual ? '' : 'hidden'; });
        aproxima(c.base, 1.02 + 0.16 * Math.exp(-9 * mod(t, RAJADA)), 0.5, 0.5);
      } else if (!cena) aproxima(c.base, 1 + 0.12 * q, 0.5, 0.5);
      else if (c.video) aproxima(c.base, 1 + (c.inteiro ? 0.6 : 1) * (empurra + pulso), 0.5, 0.5);
      else if (c.moldura) {
        aproxima(c.base, 1.02 + 0.1 * q, 0.5, 0.5);
        aproxima(c.moldura, 1.25 + 0.05 * q + (estilo.entrada ? 0.7 * (empurra + pulso) - 0.25 * Math.exp(-9 * t) : 0), 0.5, 0.5);
      } else {
        var m = M.movimentos[p.movimento], em = function (par) { return par[0] + (par[1] - par[0]) * q; };
        aproxima(c.base, em(m.zoom) + empurra + pulso, em(m.x), em(m.y));
      }
      c.textos.forEach(function (e, j) {
        var u = t - margem - 0.06 - { suave: 0.3, corte: 0.16, bocados: 0.11 }[estilo.frases] * j;
        if (estilo.frases === 'suave') {
          e.style.opacity = Math.min(1, Math.max(0, u / 0.45));
          e.style.transform = 'translateY(' + 50 * Math.pow(Math.min(1, Math.max(0, 1 - u / 0.5)), 2) + 'px)';
          return;
        }
        e.style.visibility = u < 0 ? 'hidden' : '';
        if (estilo.frases === 'corte') return;
        var lados = M.entradas[p.tipo === 'cena' ? vez(p.cena, 3, dados.variacao || 0) : 2][j], x = Math.min(1, Math.max(0, u / 0.38)) - 1;
        var falta = -(2.4 * x * x * x + 1.4 * x * x);
        e.style.transform = 'translate(' + lados[0] * falta + 'px,' + lados[1] * falta + 'px)';
      });
      if (c.video) {
        var alvo = Math.max(0, Math.min(itens[cena.id].duracao - 0.05, cena.inicio + t - margem));
        if (Math.abs(c.video.currentTime - alvo) > (corre ? 0.3 : 0.05)) c.video.currentTime = alvo;
        c.video.muted = !(corre === 'tudo' && dados.som);
        if (corre && c.video.paused) c.video.play().catch(function () {});
        if (!corre) c.video.pause();
      }
      var r = c.raiz.style;
      r.transform = r.opacity = r.clipPath = r.filter = r.maskImage = ''; r.visibility = 'visible';
      return c.raiz;
    }

    // Como se passa de uma parte para a outra (os nomes são os do "xfade" do ffmpeg, em MontagemVideo::juntar)
    function passa(p, u, a, b) {
      var lado = { esquerda: [-1, 0], direita: [1, 0], cima: [0, -1], baixo: [0, 1] }[p.transicao];
      if (lado) {
        a.style.transform = 'translate(' + lado[0] * L * u + 'px,' + lado[1] * A * u + 'px)';
        b.style.transform = 'translate(' + -lado[0] * L * (1 - u) + 'px,' + -lado[1] * A * (1 - u) + 'px)';
        a.style.filter = b.style.filter = 'url(#mt-borra-' + (lado[0] ? 'x' : 'y') + ')';
      } else if (p.transicao === 'zoom') {
        var s = Math.min(1, u * 2), v = 1 - s;
        a.style.transform = 'scale(' + 1 / Math.max(0.03, v * v * (3 - 2 * v)) + ')';
        b.style.opacity = u < 0.5 ? 0 : u * 2 - 1;
      } else if (p.transicao === 'circulo') b.style.clipPath = 'circle(' + 1110 * u + 'px at 50% 50%)';
      else if (p.transicao === 'limpa_esquerda') b.style.clipPath = 'inset(0 0 0 ' + 100 * (1 - u) + '%)';
      else if (p.transicao === 'limpa_direita') b.style.clipPath = 'inset(0 ' + 100 * (1 - u) + '% 0 0)';
      else if (p.transicao === 'limpa_cima') b.style.clipPath = 'inset(' + 100 * (1 - u) + '% 0 0 0)';
      else if (p.transicao === 'abre' || p.transicao === 'abre_alto') {
        var cheio = 'rgba(0,0,0,' + Math.min(1, 2 * u) + ') ', meio = 50 * Math.max(0, 2 * u - 1);
        b.style.maskImage = 'linear-gradient(' + (p.transicao === 'abre' ? '90deg' : '180deg') + ', transparent ' + (50 - 100 * u) + '%, ' + cheio + (50 - meio) + '%, ' + cheio + (50 + meio) + '%, transparent ' + (50 + 100 * u) + '%)';
      } else if (p.transicao === 'desfoca') { b.style.opacity = u; a.style.filter = b.style.filter = 'blur(17px)'; }
      else if (p.transicao === 'flash' || p.transicao === 'preto') { clarao.style.background = p.transicao === 'flash' ? '#fff' : '#000'; clarao.style.opacity = u < 0.3 ? u / 0.3 : 1 - (u - 0.3) / 0.7; b.style.visibility = u < 0.3 ? 'hidden' : 'visible'; }
      else if (p.transicao === 'faixas' || p.transicao === 'corte') b.style.visibility = u < 0.5 ? 'hidden' : 'visible';
      else b.style.opacity = u;
    }

    function quadro(T, so, corre) {
      var f = T * FPS, vistas = [];
      clarao.style.opacity = 0;
      fita.partes.forEach(function (p, k) {
        if (so != null ? k === so : f >= p.entra && f < p.sai) vistas.push([k, pinta(k, T, corre)]);
        else if (camadas[k]) { // a seguinte fica já carregada; as que passaram saem
          if (so != null || f >= p.sai || p.entra - f > 45) tira(k); else camadas[k].raiz.style.visibility = 'hidden';
        } else if (so == null && corre && p.entra > f && p.entra - f < 40) faz(k).raiz.style.visibility = 'hidden';
      });
      if (vistas.length > 1) { var p = fita.partes[vistas[1][0]]; passa(p, (f - p.entra) / (2 * (p.de - p.entra)), vistas[0][1], vistas[1][1]); }
      var ultima = vistas.length ? fita.partes[vistas[0][0]] : null, onde = null;
      logo.hidden = !ultima || ultima.tipo === 'fecho';
      if (so == null) fita.partes.forEach(function (p) { if (p.transicao === 'faixas' && Math.abs(f - p.de) <= 9) onde = 1080 - 4180 * (f - p.de + 9) / 18; });
      faixa.hidden = onde === null;
      if (onde !== null) faixa.style.transform = 'translateX(' + onde + 'px)';
      return vistas.length ? vistas[vistas.length - 1][0] : -1;
    }

    var eu = {
      para: function () { cancelAnimationFrame(relogio); relogio = null; musica.pause(); Object.keys(camadas).forEach(function (k) { if (camadas[k].video) camadas[k].video.pause(); }); },
      vazio: function () { eu.para(); limpa(); logo.hidden = faixa.hidden = false; faixa.hidden = true; clarao.style.opacity = 0; },
      prepara: function (d, ritmo) { eu.para(); limpa(); dados = JSON.parse(JSON.stringify(d)); estilo = M.estilos[dados.estilo]; fita = linha(M, dados, itens, ritmo); return fita; },
      // Uma parte só, parada (enquanto se escreve) ou a repetir-se
      parte: function (d, ritmo, quem, parada) {
        eu.prepara(d, ritmo);
        var k = fita.partes.findIndex(function (p) { return p.tipo === quem || p.cena === quem; });
        if (k < 0) return eu.vazio();
        var p = fita.partes[k], de = p.de / FPS, dura = (p.ate - p.de) / FPS, inicio = performance.now();
        if (parada) { quadro(de + dura * 0.75, k, false); return; }
        (function anda() { quadro(de + mod((performance.now() - inicio) / 1000, dura + 0.4 > 1.6 ? dura : dura + 0.4), k, 'uma'); relogio = requestAnimationFrame(anda); })();
      },
      tudo: function (d, ritmo, url, cada, fim) {
        eu.prepara(d, ritmo);
        var fim_s = fita.total / FPS;
        var comeca = function () {
          var inicio = performance.now(), antes = null;
          (function anda() {
            var T = (performance.now() - inicio) / 1000;
            if (T >= fim_s) { eu.para(); return fim(); }
            var k = quadro(T, null, 'tudo');
            if (k !== antes) { antes = k; cada(k < 0 ? null : fita.partes[k]); }
            if (T > fim_s - 2) musica.volume = Math.max(0, (d.som ? 0.35 : 1) * (fim_s - T) / 2);
            relogio = requestAnimationFrame(anda);
          })();
        };
        quadro(0, null, false);
        if (!url) return comeca();
        relogio = 1; // já conta como "a tocar", para se poder parar enquanto a música abre
        musica.src = url; musica.loop = true; musica.volume = d.som ? 0.35 : 1;
        var pedido = musica, vai = function () { if (relogio === 1 && pedido === musica) comeca(); };
        musica.onloadedmetadata = function () { musica.currentTime = fita.musica; };
        musica.play().then(vai, vai);
      },
    };
    return eu;
  }
  window.EnsaioMontagem = { linha: linha, palco: Ensaio };
})();
