/*
 * Modelos de posts NEXUS. Lê window.POST (vindo do dados.json do post) e monta o post.
 * Todo o texto entra como texto (nunca como HTML). No fim, ajusta o tamanho do título
 * até tudo caber e deixa no <body> data-estado="pronto" e data-avisos="..." para o
 * script scripts/gerar-post.ps1 verificar.
 */
(function () {
  'use strict';

  var BASE = document.currentScript.src.replace(/[^/]*$/, ''); // pasta modelos/
  var P = window.POST || {};
  var avisos = [];
  window.addEventListener('error', function (e) { avisos.push('erro no modelo: ' + e.message); });

  var FORMATOS = { '4:5': 'f-4x5', '1:1': 'f-1x1', '9:16': 'f-9x16' };
  var ESCALA = { '4:5': 1, '1:1': 0.86, '9:16': 1.1 };
  var TITULO = { dica: 88, produto: 80, aviso: 124, evento: 80, numero: 60, frase: 100, montra: 46, slide: 72, fecho: 110,
    caso: 76, testemunho: 62, equipa: 84 };

  var I = 'stroke-width="7"';
  var ICONES = {
    escudo: '<svg viewBox="0 0 300 340"><path ' + I + ' d="M150 12 L272 58 V160 C272 240 216 298 150 326 C84 298 28 240 28 160 V58 Z" fill="rgba(20,120,50,.28)"/><path stroke-width="3" stroke-opacity=".45" d="M150 40 L248 77 V160 C248 225 204 272 150 297 C96 272 52 225 52 160 V77 Z"/><path d="M112 160 V132 a38 38 0 0 1 76 0 V160" stroke="#eafff0" stroke-width="12"/><rect x="96" y="158" width="108" height="88" rx="14" fill="#eafff0" stroke="none"/><circle cx="150" cy="194" r="12" fill="#0b5d2a" stroke="none"/><rect x="145" y="198" width="10" height="26" rx="4" fill="#0b5d2a" stroke="none"/></svg>',
    servidor: '<svg viewBox="0 0 300 300"><g ' + I + ' fill="rgba(20,120,50,.28)"><rect x="50" y="40" width="200" height="62" rx="12"/><rect x="50" y="119" width="200" height="62" rx="12"/><rect x="50" y="198" width="200" height="62" rx="12"/></g><g fill="#eafff0" stroke="none"><circle cx="82" cy="71" r="9"/><circle cx="82" cy="150" r="9"/><circle cx="82" cy="229" r="9"/></g><path ' + I + ' d="M150 71h70M150 150h70M150 229h70"/></svg>',
    nuvem: '<svg viewBox="0 0 300 300"><path ' + I + ' fill="rgba(20,120,50,.28)" d="M92 230 H214 a52 52 0 0 0 6-103.6 a74 74 0 0 0-140 14 a45 45 0 0 0 12 89.6 Z"/><path stroke="#eafff0" stroke-width="12" d="M150 206 V128 M118 158 L150 126 L182 158"/></svg>',
    rede: '<svg viewBox="0 0 300 300"><path ' + I + ' d="M150 150 L150 55 M150 150 L58 120 M150 150 L242 120 M150 150 L92 245 M150 150 L208 245 M58 120 L150 55 L242 120 L208 245 L92 245 Z" stroke-opacity=".8"/><g fill="#eafff0" stroke="none"><circle cx="150" cy="150" r="22"/><circle cx="150" cy="55" r="14"/><circle cx="58" cy="120" r="14"/><circle cx="242" cy="120" r="14"/><circle cx="92" cy="245" r="14"/><circle cx="208" cy="245" r="14"/></g></svg>',
    energia: '<svg viewBox="0 0 300 300"><rect ' + I + ' x="50" y="88" width="180" height="124" rx="18" fill="rgba(20,120,50,.28)"/><rect ' + I + ' x="230" y="124" width="20" height="52" rx="6"/><path fill="#eafff0" stroke="none" d="M152 104 L104 160 H142 L130 198 L182 138 H144 Z"/></svg>',
    monitor: '<svg viewBox="0 0 300 300"><rect ' + I + ' x="36" y="52" width="228" height="152" rx="14" fill="rgba(20,120,50,.28)"/><path ' + I + ' d="M150 204 V246 M108 248 H192"/><path stroke="#eafff0" stroke-width="10" d="M80 160 L120 120 L150 146 L210 96"/></svg>',
    chip: '<svg viewBox="0 0 300 300"><rect ' + I + ' x="82" y="82" width="136" height="136" rx="16" fill="rgba(20,120,50,.28)"/><rect x="118" y="118" width="64" height="64" rx="8" fill="#eafff0" stroke="none"/><path ' + I + ' d="M118 82V46M150 82V46M182 82V46M118 254v-36M150 254v-36M182 254v-36M82 118H46M82 150H46M82 182H46M254 118h-36M254 150h-36M254 182h-36"/></svg>',
    check: '<svg viewBox="0 0 24 24"><path stroke-width="3" d="M4.5 12.5l5 5L19.5 7"/></svg>',
    calendario: '<svg viewBox="0 0 24 24" stroke-width="2"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg>',
    relogio: '<svg viewBox="0 0 24 24" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>',
    local: '<svg viewBox="0 0 24 24" stroke-width="2"><path d="M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg>',
    site: '<svg viewBox="0 0 24 24" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.6 2.8 3.8 5.8 3.8 9s-1.2 6.2-3.8 9c-2.6-2.8-3.8-5.8-3.8-9S9.4 5.8 12 3z"/></svg>',
    email: '<svg viewBox="0 0 24 24" stroke-width="2"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3.5 6.5l8.5 7 8.5-7"/></svg>',
    camara: '<svg viewBox="0 0 24 24" stroke-width="2"><path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/></svg>',
    telefone: '<svg viewBox="0 0 24 24" stroke-width="2"><path d="M5 3.5h3.2l1.6 4.3-2.1 1.4a11.5 11.5 0 0 0 7.1 7.1l1.4-2.1 4.3 1.6V19a1.8 1.8 0 0 1-1.9 1.8C10.4 20.3 3.7 13.6 3.2 5.4A1.8 1.8 0 0 1 5 3.5z"/></svg>'
  };
  var REDE_FUNDO = '<svg viewBox="0 0 1080 1080" fill="none" stroke="#fff" stroke-width="2"><path d="M700 120L980 300L860 560ZM860 560L1040 760L980 300M580 380L700 120M580 380L860 560"/><g fill="#fff"><circle cx="700" cy="120" r="10"/><circle cx="980" cy="300" r="14"/><circle cx="860" cy="560" r="12"/><circle cx="1040" cy="760" r="9"/><circle cx="580" cy="380" r="8"/></g></svg>';

  // ---------- ajudas ----------
  function h(tag, cls, filhos) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    (filhos || []).forEach(function (f) {
      if (f === null || f === undefined || f === '') return;
      e.appendChild(typeof f === 'string' ? document.createTextNode(f) : f);
    });
    return e;
  }
  function icone(nome, cls) {
    var s = h('span', 'ico' + (cls ? ' ' + cls : ''));
    if (ICONES[nome]) s.innerHTML = ICONES[nome]; // SVG fixo deste ficheiro, nunca texto do post
    else avisos.push('ícone desconhecido: "' + nome + '" (existem: escudo, servidor, nuvem, rede, energia, monitor, chip)');
    return s;
  }
  // "\n" muda de linha; *texto* fica a verde.
  function rico(txt) {
    var frag = document.createDocumentFragment();
    String(txt || '').split('\n').forEach(function (linha, i) {
      if (i) frag.appendChild(document.createElement('br'));
      linha.split('*').forEach(function (parte, j) {
        if (parte) frag.appendChild(j % 2 ? h('em', null, [parte]) : document.createTextNode(parte));
      });
    });
    return frag;
  }
  function imagem(src, cls, oque) {
    var i = new Image();
    i.className = cls || '';
    i.alt = '';
    i.onerror = function () { avisos.push('não encontrei ' + oque + ': ' + src); i.remove(); };
    i.src = src;
    return i;
  }
  function titulo(txt) {
    if (!txt) avisos.push('falta o título');
    var d = h('div', 'titulo');
    String(txt || '').split('\n').forEach(function (l) { d.appendChild(h('div', 'caixa', [rico(l)])); });
    return d;
  }
  function texto() { return P.texto ? h('div', 'texto', [rico(P.texto)]) : null; }
  function cta() { return P.cta ? h('div', 'cta', [P.cta]) : null; }
  function lista(itens) {
    var ul = h('ul', 'lista');
    itens.forEach(function (p) { ul.appendChild(h('li', null, [icone('check'), h('span', null, [rico(p.texto || p)])])); });
    return ul;
  }
  // Pontos com número/destaque ("3", "24h", "99,9%") viram cartões; sem destaque, viram lista.
  function pontos() {
    var itens = P.pontos || [];
    if (!itens.length) return null;
    if (!itens.some(function (p) { return p && p.destaque; })) return lista(itens);
    var d = h('div', 'pontos');
    itens.forEach(function (p) { d.appendChild(h('div', 'ponto', [h('b', null, [p.destaque || '']), h('span', null, [p.texto || ''])])); });
    return d;
  }
  function ilustracao() {
    if (P.produto) return h('div', 'ilustracao', [imagem(P.produto, 'foto', 'foto do produto')]);
    if (P.icone) return h('div', 'ilustracao', [icone(P.icone)]);
    return null;
  }
  function linhas(itens) {
    var d = h('div', 'linhas');
    itens.forEach(function (it) { if (it[1]) d.appendChild(h('div', 'linha', [icone(it[0]), it[1]])); });
    return d.children.length ? d : null;
  }

  // ---------- montagem ----------
  var modelo = P.modelo;
  if (!TITULO[modelo]) { avisos.push('modelo desconhecido: "' + modelo + '" (use dica, produto, aviso, evento, numero, frase, montra, caso, testemunho ou equipa)'); modelo = 'aviso'; }
  var formato = P.formato || '4:5';
  if (!FORMATOS[formato]) { avisos.push('formato desconhecido: "' + formato + '"'); formato = '4:5'; }

  // ---------- carrossel: slide 0 = capa (o post normal), depois um slide por ponto e no fim os contactos ----------
  var SLIDES = P.carrossel && Array.isArray(P.slides) ? P.slides : [];
  var N = SLIDES.length ? Math.max(0, Math.min(parseInt(P.slide, 10) || 0, SLIDES.length + 1)) : 0;
  var TOTAL = SLIDES.length ? SLIDES.length + 2 : 1;
  if (N > 0) modelo = N > SLIDES.length ? 'fecho' : 'slide';

  // Aviso de fecho/feriado = a imagem "OUT OF OFFICE" da NEXUS (escritório, logótipo e caixas já desenhados),
  // como no email aos parceiros (24 nov, a pedido). O post só acrescenta a data e o "Voltamos na…".
  // Com "imagem_aviso": "foto" (17 dez, ex.: uma foto de Natal) o aviso fica como os outros posts: foto, logótipo e título.
  var ooo = modelo === 'aviso' && N === 0 && !(P.imagem_aviso === 'foto' && (P.foto || P.fundo));
  var post = h('div', 'post ' + FORMATOS[formato] + ' m-' + modelo + (ooo ? ' ooo' : ''));

  // Foto de fundo (equipa, instalação, produto ou da IA de imagens), em qualquer tipo de post.
  // Na "frase" o tom verde forte é o habitual (foto toda verde, como no feed da NEXUS).
  // Nos slides do carrossel o fundo é sempre o verde da marca, para o texto se ler bem.
  var foto = N === 0 ? P.foto || P.fundo : null;
  if (ooo) {
    var fgo = h('div', 'fundo-gerado');
    fgo.innerHTML = REDE_FUNDO;
    post.appendChild(fgo);
    post.appendChild(imagem(BASE + 'email/out-of-office.jpg', 'ooo-fundo', 'imagem "Out of office"'));
    post.appendChild(h('div', 'tom ooo-tom'));
  } else if (foto) {
    var img = imagem(foto, 'fundo', 'foto');
    img.style.objectPosition = { topo: 'center 15%', baixo: 'center 85%' }[P.enquadramento] || 'center center';
    post.appendChild(img);
    var tomPorDefeito = modelo === 'frase' ? 'forte' : 'suave';
    post.appendChild(h('div', 'tom tom-' + (['nenhum', 'suave', 'forte'].indexOf(P.tom) >= 0 ? P.tom : tomPorDefeito)));
  } else {
    var fg = h('div', 'fundo-gerado' + (modelo === 'montra' ? ' escuro' : ''));
    fg.innerHTML = REDE_FUNDO;
    post.appendChild(fg);
  }

  var logoCentro = h('div', 'logo-centro', [imagem(BASE + 'logo-nexus.png', '', 'logótipo'), h('div', 'sub', ['IT SOLUTIONS'])]);
  var contador = (N + 1) + ' / ' + TOTAL;

  if (modelo === 'slide') { // slide do carrossel: destaque grande, título e texto
    var s = SLIDES[N - 1] || {};
    if (!s.titulo && !s.texto) avisos.push('o slide está vazio');
    post.appendChild(h('header', 'cabeca-centro', [logoCentro]));
    post.appendChild(h('div', 'contador', [contador]));
    post.appendChild(h('main', null, [
      s.destaque ? h('div', 'slide-destaque', [s.destaque]) : null,
      s.titulo ? titulo(s.titulo) : null,
      s.texto ? h('div', 'slide-texto', [rico(s.texto)]) : null,
    ]));
    post.appendChild(h('div', 'deslize', ['›››']));
    document.body.appendChild(post);
  } else if (modelo === 'fecho') { // último slide: contactos da NEXUS
    post.appendChild(h('header', 'cabeca-centro', [logoCentro]));
    post.appendChild(h('main', 'centro', [
      h('h1', 'frase-titulo', [rico(P.fecho || 'Fale com a\n*NEXUS*')]),
      P.cta ? h('div', 'frase-sub', [P.cta]) : null,
      linhas([['site', P.site || 'nexus-solutions.pt'], ['email', 'info@nexus-solutions.pt'], ['telefone', '229 437 980']]),
    ]));
    post.appendChild(h('div', 'contador', [contador]));
    document.body.appendChild(post);
  } else if (modelo === 'numero' || modelo === 'frase' || modelo === 'montra') {
    // ---------- layouts do feed da NEXUS: número em destaque, frase, produto em destaque ----------
    if (modelo === 'numero') {
      if (!P.numero) avisos.push('falta o número (ex.: 5)');
      if (!P.titulo) avisos.push('falta o título');
      post.appendChild(h('header', 'cabeca-centro', [logoCentro]));
      post.appendChild(h('main', null, [
        h('div', 'bloco-numero', [h('div', 'numero-grande', [P.numero || '?']), h('div', 'numero-titulo', [rico(P.titulo)])]),
        texto(),
      ]));
    } else if (modelo === 'frase') {
      if (!P.titulo) avisos.push('falta a frase');
      post.appendChild(h('main', 'centro', [
        h('h1', 'frase-titulo', [rico(P.titulo)]),
        P.texto ? h('div', 'frase-sub', [rico(P.texto)]) : null,
      ]));
      post.appendChild(h('footer', 'rodape-logo', [logoCentro]));
    } else { // montra: produto em destaque
      if (!P.produto) avisos.push('falta a foto do produto (de preferência PNG com fundo transparente)');
      post.appendChild(h('header', 'cabeca-verde', [imagem(BASE + 'email/cabecalho.png', 'cabeca-verde-img', 'cabeçalho verde')]));
      var produto = P.produto
        ? h('div', 'ilustracao montra-foto', [imagem(P.produto, 'foto', 'foto do produto')])
        : h('div', 'ilustracao', [icone(P.icone || 'monitor')]);
      post.appendChild(h('main', null, [produto, h('div', 'montra-titulo', [rico(P.titulo)]), texto()]));
      post.appendChild(h('footer', 'rodape-parceiro', [
        P.parceiro ? h('div', 'powered', [h('span', null, ['Powered by']), imagem(P.parceiro, '', 'logótipo do parceiro')]) : h('span'),
        h('span', 'site', [P.site || 'nexus-solutions.pt']),
      ]));
    }
    document.body.appendChild(post);
  } else {
  // Padrão do feed da NEXUS: logótipo ao centro em cima, foto a ocupar o post, título em caixas verde-escuras
  // em baixo, texto de apoio em maiúsculas, sem etiqueta nem barra de rodapé. O produto leva o cabeçalho verde
  // "We make IT for you" (como os posts da Riello e da ASUS).
  if (modelo === 'produto') {
    post.appendChild(h('header', 'cabeca-verde', [imagem(BASE + 'email/cabecalho.png', 'cabeca-verde-img', 'cabeçalho verde')]));
  } else if (ooo) {
    // o logótipo já vem na imagem "Out of office"
  } else {
    post.appendChild(h('header', 'cabeca-centro', [logoCentro]));
  }
  var parceiro = modelo === 'produto' && P.parceiro ? h('div', 'parceiro', [imagem(P.parceiro, '', 'logótipo do parceiro')]) : null;

  var conteudo;
  if (modelo === 'dica') {
    conteudo = [ilustracao(), titulo(P.titulo), texto(), pontos(), cta()];
  } else if (modelo === 'produto') {
    conteudo = [ilustracao(), parceiro, titulo(P.titulo), texto(), P.pontos && P.pontos.length ? lista(P.pontos) : null, cta()];
  } else if (modelo === 'aviso') {
    // com a imagem "OUT OF OFFICE" o título já vem nela: o do post fica para o painel e o texto alternativo; com foto, aparece
    if (!P.data && !P.texto) avisos.push('falta a data ou o texto (ex.: "Voltamos na quarta-feira")');
    conteudo = [ooo ? null : titulo(P.titulo), linhas([['calendario', P.data], ['relogio', P.hora]]), texto()];
  } else if (modelo === 'caso') {
    // Caso de cliente (17 dez): etiqueta, cliente, o que se fez e os resultados em cartões
    if (!P.cliente) avisos.push('falta o cliente (ex.: "Clínica do Porto · Saúde")');
    conteudo = [h('div', 'etiqueta-tipo', ['Caso de sucesso']), P.cliente ? h('div', 'cliente', [P.cliente]) : null,
      titulo(P.titulo), texto(), pontos()];
  } else if (modelo === 'testemunho') {
    // Testemunho (17 dez): a citação numa caixa, com as aspas, e quem a disse
    if (!P.titulo) avisos.push('falta a citação');
    if (!P.autor) avisos.push('falta o nome de quem disse a citação');
    conteudo = [h('div', 'aspas', ['“']), h('div', 'citacao', [rico(P.titulo)]),
      h('div', 'autor', [h('b', null, [P.autor || '']), P.cargo ? h('span', null, [P.cargo]) : null])];
  } else if (modelo === 'equipa') {
    // Equipa e bastidores (17 dez): a foto verdadeira da equipa a ocupar o post
    if (!foto) avisos.push('falta a foto da equipa');
    conteudo = [h('div', 'etiqueta-tipo', ['Equipa NEXUS']), titulo(P.titulo), texto(),
      P.nafoto ? h('div', 'nafoto', [icone('camara'), P.nafoto]) : null];
  } else { // evento
    var ev = P.evento || {};
    if (!ev.dia || !ev.mes) avisos.push('falta evento.dia ou evento.mes');
    conteudo = [ilustracao(),
      h('div', 'evento-topo', [h('div', 'data-card', [h('div', 'dia', [ev.dia || '?']), h('div', 'mes', [ev.mes || ''])]), titulo(P.titulo)]),
      linhas([['relogio', ev.hora], ['local', ev.local]]), texto(), cta()];
  }
  post.appendChild(h('main', null, conteudo));
  document.body.appendChild(post);
  // Pessoas e clientes são reais: o texto de exemplo tem de ser trocado antes de publicar
  if (/^Nome d/i.test(P.cliente || '') || /^Nome Apelido/i.test(P.autor || '') || /quem aparece/i.test(P.nafoto || '')) {
    avisos.push('troque o texto de exemplo pelos nomes verdadeiros (cliente, pessoa ou quem aparece na foto)');
  }
  } // fim dos modelos dica / produto / aviso / evento / caso / testemunho / equipa

  // Capa de um carrossel: convida a deslizar (no rodapé, onde estaria o site, que vai no último slide).
  if (N === 0 && SLIDES.length) post.appendChild(h('div', 'deslize', ['›››']));

  // ---------- ajustar o texto ao espaço ----------
  // "tamanho_letra" (17 dez): pequena / grande, pedido no editor ou à IA ("as letras estão muito grandes").
  // O aviso com foto tem um título de 3 caixas por cima da foto: mais pequeno do que o tamanho do aviso habitual.
  var LETRA = { pequena: 0.8, grande: 1.15 }[P.tamanho_letra] || 1;
  var t0 = TITULO[modelo] * ESCALA[formato] * LETRA * (modelo === 'aviso' && !ooo ? 0.72 : 1);
  var t = t0;
  function aplica() {
    post.style.setProperty('--t', t + 'px');
    post.style.setProperty('--x', Math.max(28 * Math.min(1, LETRA), 36 * LETRA * Math.max(0.8, t / t0)) + 'px');
  }
  // inteiro = cada linha do título fica numa só linha (sem partir a meio).
  function cabe(inteiro) {
    var main = post.querySelector('main');
    if (main.scrollHeight > main.clientHeight + 1) return false;
    // O conteúdo está alinhado em baixo: quando não cabe, sai por cima (o scrollHeight não o apanha).
    var m = main.getBoundingClientRect();
    var est = getComputedStyle(main);
    var cima = m.top + parseFloat(est.paddingTop) - 1;
    var baixo = m.bottom - parseFloat(est.paddingBottom) + 1;
    for (var k = 0; k < main.children.length; k++) {
      var c = main.children[k].getBoundingClientRect();
      if (c.top < cima || c.bottom > baixo) return false;
    }
    var il = post.querySelector('.ilustracao');
    if (il && il.clientHeight < 200) return false;
    var largos = post.querySelectorAll('.caixa, .ponto, .linha, .lista li, .numero-titulo, .frase-titulo, .montra-titulo, .slide-destaque, .cliente, .citacao, .autor, .nafoto');
    for (var i = 0; i < largos.length; i++) if (largos[i].scrollWidth > largos[i].clientWidth + 1) return false;
    if (inteiro) {
      var caixas = post.querySelectorAll('.caixa');
      for (var j = 0; j < caixas.length; j++) if (caixas[j].clientHeight > t * 1.06 * 1.5 + 8) return false;
    }
    return true;
  }
  function encolhe(inteiro, minimo) {
    t = t0;
    aplica();
    while (!cabe(inteiro) && t > t0 * minimo) {
      t -= 2;
      aplica();
    }
    return cabe(inteiro);
  }
  function ajusta() {
    // 1.º tenta sem partir as linhas do título; 2.º sem o ícone decorativo; por fim deixa partir.
    var ok = encolhe(true, 0.72);
    var il = post.querySelector('.ilustracao');
    if (!ok && il && !il.querySelector('.foto')) {
      il.remove();
      avisos.push('o ícone saiu por falta de espaço');
      ok = encolhe(true, 0.72);
    }
    if (!ok) {
      ok = encolhe(false, 0.6);
      if (ok) avisos.push('o título só coube partido em mais linhas: considere encurtá-lo');
    }
    if (!ok) avisos.push('o texto não cabe: encurte o título, o texto ou os pontos');
    // Reels (16 dez): o PostRenderer pede o post em camadas (fundo, cabeça, título, resto) e o ffmpeg junta-as num vídeo
    if (P.camada) document.body.classList.add('camada-' + P.camada);
    document.body.setAttribute('data-avisos', avisos.join(' | '));
    document.body.setAttribute('data-estado', 'pronto');
    // Lido pelo scripts/gerar-post.ps1 no registo do Edge.
    console.log('NEXUS-ESTADO:pronto');
    avisos.forEach(function (a) { console.log('NEXUS-AVISO:' + a); });
    // Dentro do editor do painel, mostra os avisos ao lado da pré-visualização.
    if (window.parent !== window) window.parent.postMessage({ nexus: 'pronto', avisos: avisos }, '*');
  }

  window.addEventListener('load', function () {
    (document.fonts ? document.fonts.ready : Promise.resolve()).then(ajusta);
  });
})();
