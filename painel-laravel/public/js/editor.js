/* Editor de posts do painel: campos → pré-visualização ao vivo (public/modelos/modelos.js) → o servidor gera o PNG. */
(function () {
  'use strict';

  var E = window.EDITOR || {};
  var $ = function (s, el) { return (el || document).querySelector(s); };
  var $$ = function (s, el) { return Array.prototype.slice.call((el || document).querySelectorAll(s)); };
  var form = $('#form-post');
  var ALTURA = { '4:5': 1350, '1:1': 1080, '9:16': 1920 };
  var alterado = false;

  // ---------- contador da legenda (limite do Instagram: 2200) ----------
  var legenda = $('#legenda');
  function contaLegenda() { $('#conta-legenda').textContent = '(' + legenda.value.length + ' / 2200)'; }
  if (legenda) { legenda.addEventListener('input', contaLegenda); contaLegenda(); }

  form.addEventListener('input', function () { alterado = true; });
  window.addEventListener('beforeunload', function (e) { if (alterado && !window.SAIR_SEM_AVISO) { e.preventDefault(); e.returnValue = ''; } });
  form.addEventListener('submit', function () {
    alterado = false;
    if (E.design) $('#design-json').value = JSON.stringify(ler());
    var b = $('#btn-guardar');
    b.disabled = true;
    b.textContent = E.design ? 'A gerar a imagem…' : 'A guardar…';
  });

  // ---------- IA na legenda: muda a legenda na hora; só fica guardada com "Guardar" ----------
  var antes = null;
  function estadoIa(texto) { $('#ia-estado').textContent = texto; }
  $$('.ia-legenda [data-acao]').forEach(function (botao) {
    botao.addEventListener('click', function () {
      var titulo = $('#design [data-campo=titulo]');
      var texto = $('#design [data-campo=texto]');
      var video = E.contexto ? E.contexto() : null; // post em vídeo (montagem.js)
      var menu = botao.closest('details');
      if (menu) menu.open = false;
      $$('.ia-legenda button').forEach(function (b) { b.disabled = true; });
      estadoIa('A IA está a escrever…');
      fetch(E.legendaIa, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': E.csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' },
        body: JSON.stringify({
          acao: botao.dataset.acao,
          legenda: legenda.value,
          titulo: video ? video.titulo : titulo ? titulo.value : '',
          texto: video ? video.texto : texto ? texto.value : '',
        }),
      })
        .then(function (r) {
          return r.json().catch(function () { return {}; }).then(function (j) {
            if (!r.ok) throw new Error(j.message || ('Erro ' + r.status));
            return j;
          });
        })
        .then(function (j) {
          antes = legenda.value;
          legenda.value = j.legenda;
          contaLegenda();
          alterado = true;
          $('#ia-desfazer').hidden = false;
          estadoIa('Feito. Reveja e carregue em “Guardar”.');
        })
        .catch(function (err) { estadoIa('Não foi possível: ' + err.message); })
        .then(function () { $$('.ia-legenda button').forEach(function (b) { b.disabled = false; }); });
    });
  });
  var desfazer = $('#ia-desfazer');
  if (desfazer) {
    desfazer.addEventListener('click', function () {
      if (antes === null) return;
      legenda.value = antes;
      antes = null;
      contaLegenda();
      desfazer.hidden = true;
      estadoIa('Legenda anterior reposta.');
    });
  }

  if (!E.design) return; // post sem modelo: só legenda, data e redes

  var imagens = { foto: E.design.foto || E.design.fundo || '', produto: E.design.produto || '', parceiro: E.design.parceiro || '' };

  // ---------- preencher ----------
  $$('[data-campo]').forEach(function (el) {
    var v = E.design[el.dataset.campo];
    if (el.tagName === 'SELECT' && (v === undefined || v === null || v === '')) return; // fica a 1.ª opção
    el.value = v === undefined || v === null ? '' : v;
  });
  if (!E.design.formato) $('#f-formato').value = '4:5';
  var ev = E.design.evento || {};
  $$('[data-evento]').forEach(function (el) { el.value = ev[el.dataset.evento] || ''; });
  $('#f-pontos').value = (E.design.pontos || []).map(function (p) {
    return typeof p === 'string' ? p : (p.destaque ? p.destaque + ' | ' : '') + (p.texto || '');
  }).join('\n');

  // ---------- aviso: a data e o "Voltamos na…" seguem o dia de publicação (igual a App\Support\AvisoDatas) ----------
  // O aviso sai na véspera ("Amanhã estamos fechados"): data = dia seguinte; volta = próximo dia útil.
  // Só muda os campos que ainda não foram escritos à mão (vazios, o exemplo do modelo ou o último valor automático).
  var DIAS = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
  var MESES = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
  function diaIso(d) { return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); }
  function avisoPara(valor) {
    if (!/^\d{4}-\d{2}-\d{2}/.test(valor || '')) return null;
    var p = valor.slice(0, 10).split('-');
    var fecho = new Date(+p[0], +p[1] - 1, +p[2] + 1);
    var volta = new Date(fecho.getTime());
    do { volta.setDate(volta.getDate() + 1); }
    while (volta.getDay() === 0 || volta.getDay() === 6 || (E.feriados || []).indexOf(diaIso(volta)) >= 0);
    var dia = DIAS[fecho.getDay()];
    return {
      data: dia.charAt(0).toUpperCase() + dia.slice(1) + ', ' + fecho.getDate() + ' de ' + MESES[fecho.getMonth()],
      texto: 'Voltamos na ' + DIAS[volta.getDay()] + '. Obrigado pela compreensão!',
    };
  }
  var quando = $('input[name=scheduled_at]');
  var avisoAuto = avisoPara(quando && quando.value) || {};
  if (quando) {
    quando.addEventListener('change', function () {
      var novo = avisoPara(quando.value);
      if (!novo || $('#f-modelo').value !== 'aviso') return;
      ['data', 'texto'].forEach(function (k) {
        var el = $('#design [data-campo=' + k + ']');
        var v = el.value.trim();
        if (v === '' || v === avisoAuto[k] || v === (E.avisoExemplo || {})[k]) {
          el.value = novo[k];
          el.dispatchEvent(new Event('input', { bubbles: true })); // atualiza a pré-visualização
        }
      });
      avisoAuto = novo;
    });
  }

  // ---------- carrossel: capa (este post) + um slide por ponto + contactos ----------
  var MAX_SLIDES = 8;
  var listaSlides = $('#slides-lista');
  var caixaCarrossel = $('#f-carrossel');
  var slideAtual = 0; // imagem mostrada na pré-visualização (0 = capa)

  function criarSlide(s) {
    var li = document.createElement('li');
    li.className = 'slide-item';
    // HTML fixo; os textos entram só como .value
    li.innerHTML = '<div class="slide-cabeca"><b></b><button type="button" class="btn pequeno slide-tirar">Tirar</button></div>'
      + '<div class="slide-campos"><label>Destaque <small>ex.: 1, 24h</small><input data-s="destaque" maxlength="12"></label>'
      + '<label>Título <small>Enter muda de linha · <code>*palavra*</code> a verde</small><textarea data-s="titulo" rows="2" maxlength="120"></textarea></label></div>'
      + '<label>Texto <small>1 ou 2 frases</small><textarea data-s="texto" rows="3" maxlength="400"></textarea></label>';
    ['destaque', 'titulo', 'texto'].forEach(function (k) { $('[data-s=' + k + ']', li).value = s[k] || ''; });
    $('.slide-tirar', li).addEventListener('click', function () {
      li.remove();
      numerarSlides();
      alterado = true;
      previa();
    });
    listaSlides.appendChild(li);
    return li;
  }
  function numerarSlides() {
    $$('.slide-item', listaSlides).forEach(function (li, i) { $('.slide-cabeca b', li).textContent = 'Slide ' + (i + 2); });
    $('#slide-mais').hidden = listaSlides.children.length >= MAX_SLIDES;
  }
  function lerSlides() {
    return $$('.slide-item', listaSlides).map(function (li) {
      var s = {};
      ['destaque', 'titulo', 'texto'].forEach(function (k) {
        var v = $('[data-s=' + k + ']', li).value.replace(/\r/g, '').trim();
        if (v) s[k] = v;
      });
      return s;
    }).filter(function (s) { return s.titulo || s.texto; });
  }
  function carrosselLigado() {
    return caixaCarrossel && caixaCarrossel.checked && !caixaCarrossel.closest('[hidden]') && $('#f-formato').value !== '9:16';
  }
  function estadoCarrossel() {
    var stories = $('#f-formato').value === '9:16';
    caixaCarrossel.disabled = stories;
    caixaCarrossel.closest('label').title = stories ? 'Os Stories não têm carrossel: escolha o formato 4:5 ou 1:1.' : '';
    $('#slides').hidden = !caixaCarrossel.checked || stories;
  }
  if (caixaCarrossel) {
    if (E.design.carrossel && E.design.slides) {
      caixaCarrossel.checked = true;
      E.design.slides.forEach(criarSlide);
    }
    numerarSlides();
    estadoCarrossel();

    caixaCarrossel.addEventListener('change', function () {
      if (caixaCarrossel.checked && !listaSlides.children.length) {
        // Os pontos que já estiverem escritos passam a ser os slides; senão, 3 slides em branco.
        var pontos = $('#f-pontos').value.split('\n').map(function (l) { return l.trim(); }).filter(Boolean);
        if (pontos.length && visivel($('#f-pontos'))) {
          pontos.slice(0, MAX_SLIDES).forEach(function (l, i) {
            var k = l.indexOf('|');
            criarSlide(k >= 0 ? { destaque: l.slice(0, k).trim(), titulo: l.slice(k + 1).trim() } : { destaque: String(i + 1), titulo: l });
          });
          $('#f-pontos').value = '';
        } else {
          for (var i = 1; i <= 3; i++) criarSlide({ destaque: String(i) });
        }
        numerarSlides();
      }
      estadoCarrossel();
      slideAtual = caixaCarrossel.checked ? 1 : 0;
      previa();
    });
    $('#slide-mais').addEventListener('click', function () {
      var li = criarSlide({ destaque: String(listaSlides.children.length + 1) });
      numerarSlides();
      alterado = true;
      slideAtual = listaSlides.children.length;
      previa();
      $('[data-s=titulo]', li).focus();
    });
    // Ao escrever num slide, a pré-visualização mostra esse slide.
    $('#design').addEventListener('focusin', function (e) {
      if (!carrosselLigado() || e.target === caixaCarrossel) return;
      var li = e.target.closest('.slide-item');
      var novo = li ? $$('.slide-item', listaSlides).indexOf(li) + 1
        : (e.target.dataset.campo === 'fecho' ? lerSlides().length + 1 : 0);
      if (novo !== slideAtual) { slideAtual = novo; previa(); }
    });
    $('#slide-ant').addEventListener('click', function () { slideAtual = Math.max(0, slideAtual - 1); previa(); });
    $('#slide-seg').addEventListener('click', function () { slideAtual++; previa(); });
  }

  function mostrarCampos() {
    var modelo = $('#f-modelo').value;
    $$('[data-modelos]').forEach(function (el) { el.hidden = el.dataset.modelos.split(' ').indexOf(modelo) < 0; });
  }
  function mostrarImagens() {
    $$('[data-imagem]').forEach(function (bloco) {
      var nome = imagens[bloco.dataset.imagem] || '';
      $('.nome', bloco).textContent = nome;
      $('.tirar', bloco).hidden = !nome;
    });
  }
  mostrarCampos();
  mostrarImagens();

  // ---------- ler os campos ----------
  function visivel(el) { return !el.closest('[hidden]'); }
  function ler() {
    var modelo = $('#f-modelo').value;
    var d = { modelo: modelo, formato: $('#f-formato').value };
    $$('#design [data-campo]').forEach(function (el) {
      var k = el.dataset.campo;
      if (k === 'modelo' || k === 'formato' || !visivel(el)) return;
      var v = el.value.replace(/\r/g, '').trim();
      if (v) d[k] = v;
    });
    if (visivel($('#f-pontos'))) {
      var pontos = $('#f-pontos').value.split('\n').map(function (l) { return l.trim(); }).filter(Boolean).map(function (l) {
        var i = l.indexOf('|');
        return i >= 0 ? { destaque: l.slice(0, i).trim(), texto: l.slice(i + 1).trim() } : l;
      });
      if (pontos.length) d.pontos = pontos;
    }
    if (modelo === 'evento') {
      var e = {};
      $$('[data-evento]').forEach(function (el) { if (el.value.trim()) e[el.dataset.evento] = el.value.trim(); });
      d.evento = e;
    }
    $$('[data-imagem]').forEach(function (bloco) {
      var k = bloco.dataset.imagem;
      if (imagens[k] && visivel(bloco)) d[k] = imagens[k];
    });
    if (caixaCarrossel && carrosselLigado()) {
      var slides = lerSlides();
      if (slides.length) { d.carrossel = true; d.slides = slides; }
    }
    return d;
  }

  // ---------- pré-visualização ----------
  var temporizador = null;
  var formato = '4:5';
  var vista = 'feed'; // "feed" ou "stories"
  $$('#vista-previa button').forEach(function (b) {
    b.addEventListener('click', function () { vista = b.dataset.vista; previa(); });
  });
  // Marcar ou tirar "Stories" nas redes mostra ou esconde a escolha Feed | Stories.
  $$('input[name="networks[]"]').forEach(function (c) { c.addEventListener('change', previaDepois); });
  // Opções do Reel (animação, duração, música): só com a rede "Reels" marcada
  var reelCaixa = $('#reel-opcoes'), reelRede = $('input[name="networks[]"][value="Reels"]');
  if (reelCaixa && reelRede) reelRede.addEventListener('change', function () { reelCaixa.hidden = !reelRede.checked; });

  // O post (1080 px de largura) é encolhido para caber no espaço livre, sem obrigar a fazer scroll.
  function ajustaEscala() {
    var area = $('#area-previa');
    var altura = ALTURA[formato] || 1350;
    var estreito = window.matchMedia('(max-width: 960px)').matches;
    var w = estreito ? Math.min(area.clientWidth, 520) : area.clientWidth;
    var h = estreito ? window.innerHeight * 0.75 : area.clientHeight;
    var escala = Math.min(w / 1080, h / altura);
    if (!(escala > 0)) escala = 0.4;
    var f = $('#previa');
    f.style.height = altura + 'px';
    f.style.transform = 'scale(' + escala + ')';
    $('#moldura').style.width = Math.floor(1080 * escala) + 'px';
    $('#moldura').style.height = Math.floor(altura * escala) + 'px';
  }
  if (window.ResizeObserver) new ResizeObserver(ajustaEscala).observe($('#area-previa'));
  window.addEventListener('resize', ajustaEscala);

  function previa() {
    var d = ler();
    // Stories: o servidor faz a versão 9:16 da capa (sem carrossel); aqui mostra-se igual.
    var comStories = !!$('input[name="networks[]"][value="Stories"]:checked') && d.formato !== '9:16';
    $('#vista-previa').hidden = !comStories;
    if (!comStories) vista = 'feed';
    $$('#vista-previa button').forEach(function (b) { b.classList.toggle('ativo', b.dataset.vista === vista); });
    if (vista === 'stories') {
      d.formato = '9:16';
      delete d.carrossel; delete d.slides; delete d.fecho;
    }
    formato = d.formato;
    // Carrossel: mostra a imagem escolhida nas setas (capa, slides ou contactos).
    var total = d.carrossel ? d.slides.length + 2 : 1;
    slideAtual = Math.max(0, Math.min(slideAtual, total - 1));
    if (d.carrossel) d.slide = slideAtual;
    var nav = $('#slides-nav');
    if (nav) {
      nav.hidden = total === 1;
      $('#slide-qual').textContent = (slideAtual === 0 ? 'Capa' : slideAtual === total - 1 ? 'Contactos' : 'Slide ' + (slideAtual + 1))
        + ' · ' + (slideAtual + 1) + ' / ' + total;
      $('#slide-ant').disabled = slideAtual === 0;
      $('#slide-seg').disabled = slideAtual >= total - 1;
    }
    var json = JSON.stringify(d).replace(/</g, '\\u003c');
    var html = '<!doctype html><html lang="pt"><head><meta charset="utf-8">'
      + '<base href="' + E.pasta + '">'
      + '<link href="' + E.modelos + 'modelos.css" rel="stylesheet"></head><body>'
      + '<script>window.POST = ' + json + ';<\/script><script src="' + E.modelos + 'modelos.js"><\/script></body></html>';
    ajustaEscala();
    $('#previa').srcdoc = html;
  }
  function previaDepois() { clearTimeout(temporizador); temporizador = setTimeout(previa, 350); }

  window.addEventListener('message', function (e) {
    if (e.source !== $('#previa').contentWindow || !e.data || e.data.nexus !== 'pronto') return;
    var caixa = $('#avisos-vivo');
    caixa.innerHTML = '';
    var lista = e.data.avisos || [];
    (lista.length ? lista : ['Tudo certo: o texto cabe.']).forEach(function (a) {
      var p = document.createElement('div');
      p.className = lista.length ? 'aviso amarelo' : 'aviso';
      p.textContent = (lista.length ? '⚠ ' : '✓ ') + a;
      caixa.appendChild(p);
    });
  });

  $('#design').addEventListener('input', function (e) {
    if (e.target.id === 'f-modelo') mostrarCampos();
    if (e.target.id === 'f-formato' && caixaCarrossel) estadoCarrossel();
    previaDepois();
  });

  // ---------- enviar imagens ----------
  $$('[data-imagem]').forEach(function (bloco) {
    var k = bloco.dataset.imagem;
    var input = $('input[type=file]', bloco);
    input.addEventListener('change', function () {
      if (!input.files[0]) return;
      var fd = new FormData();
      fd.append('ficheiro', input.files[0]);
      $('.nome', bloco).textContent = 'a enviar…';
      fetch(E.upload, { method: 'POST', body: fd, headers: { 'X-CSRF-TOKEN': E.csrf, 'Accept': 'application/json' } })
        .then(function (r) {
          return r.json().catch(function () { return {}; }).then(function (j) {
            if (!r.ok) throw new Error(j.message || ('Erro ' + r.status));
            return j;
          });
        })
        .then(function (j) {
          imagens[k] = j.nome;
          alterado = true;
          // Com imagem de fundo, o ícone tapava-a: tira-se (pode voltar a escolher-se).
          var icone = $('#design [data-campo=icone]');
          if (k === 'foto' && icone && icone.value) icone.value = '';
        })
        .catch(function (err) { alert('A imagem não foi enviada: ' + err.message); })
        .then(function () { input.value = ''; mostrarImagens(); previa(); });
    });
    $('.tirar', bloco).addEventListener('click', function () { imagens[k] = ''; alterado = true; mostrarImagens(); previa(); });
  });

  // ---------- imagem de fundo a partir de um endereço (da imagem ou da página de uma notícia) ----------
  function usarEndereco() {
    var campo = $('#foto-url'), botao = $('#foto-url-ir'), estado = $('#foto-url-estado'), url = campo.value.trim();
    if (botao.disabled) return;
    if (!url) { campo.focus(); return; }
    if (!/^https?:\/\//i.test(url)) campo.value = url = 'https://' + url;
    botao.disabled = true;
    estado.className = '';
    estado.textContent = 'A ir buscar a imagem…';
    fetch(E.endereco, {
      method: 'POST',
      headers: { 'X-CSRF-TOKEN': E.csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' },
      body: JSON.stringify({ url: url }),
    })
      .then(lerJson)
      .then(function (j) {
        imagens.foto = j.nome;
        alterado = true;
        var icone = $('#design [data-campo=icone]');
        if (icone && icone.value) icone.value = '';
        var pequena = j.largura < 800 || j.altura < 600;
        estado.className = pequena ? 'atencao' : '';
        estado.textContent = 'Imagem de ' + j.site + ' (' + j.largura + '×' + j.altura + ').'
          + (pequena ? ' É pequena: pode ficar pouco nítida.' : '') + ' Confirme que a NEXUS a pode usar.';
        mostrarImagens();
        previa();
      })
      .catch(function (err) { estado.className = 'atencao'; estado.textContent = 'A imagem não foi usada: ' + err.message; })
      .then(function () { botao.disabled = false; });
  }
  $('#foto-url-ir').addEventListener('click', usarEndereco);
  $('#foto-url').addEventListener('keydown', function (e) {
    if (e.key === 'Enter') { e.preventDefault(); usarEndereco(); } // não submete o formulário do post
  });

  // ---------- procurar imagem no Pexels ----------
  var grelha = $('#pexels-grelha');
  function lerJson(r) {
    return r.json().catch(function () { return {}; }).then(function (j) {
      if (!r.ok) throw new Error(j.message || ('Erro ' + r.status));
      return j;
    });
  }
  function aviso(texto) {
    grelha.innerHTML = '';
    var p = document.createElement('p');
    p.className = 'origem';
    p.textContent = texto;
    grelha.appendChild(p);
  }
  function procurarPexels() {
    var q = $('#pexels-q').value.trim();
    if (!q) return;
    aviso('A procurar…');
    fetch(E.pexels.procurar + '?q=' + encodeURIComponent(q) + '&formato=' + encodeURIComponent($('#f-formato').value),
      { headers: { 'Accept': 'application/json' } })
      .then(lerJson)
      .then(function (j) {
        if (!j.fotos.length) return aviso('Sem resultados. Experimente outras palavras.');
        grelha.innerHTML = '';
        if (j.pesquisa && j.pesquisa.toLowerCase() !== q.toLowerCase()) {
          var nota = document.createElement('p');
          nota.className = 'origem procura-nota';
          nota.textContent = 'Pesquisado como: ' + j.pesquisa;
          grelha.appendChild(nota);
        }
        j.fotos.forEach(function (f) {
          var b = document.createElement('button');
          b.type = 'button';
          b.className = 'procura-foto';
          b.title = (f.alt ? f.alt + ' · ' : '') + 'Foto: ' + f.fotografo + (f.usada ? ' · Já usada noutro post' : '');
          if (f.usada) b.classList.add('usada');
          var img = new Image();
          img.src = f.miniatura;
          img.alt = f.alt;
          img.loading = 'lazy';
          b.appendChild(img);
          b.addEventListener('click', function () { usarPexels(f.id, b); });
          grelha.appendChild(b);
        });
      })
      .catch(function (err) { aviso('Não foi possível procurar: ' + err.message); });
  }
  function usarPexels(id, botao) {
    botao.classList.add('a-carregar');
    fetch(E.pexels.usar, {
      method: 'POST',
      headers: { 'X-CSRF-TOKEN': E.csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' },
      body: JSON.stringify({ id: id }),
    })
      .then(lerJson)
      .then(function (j) {
        imagens.foto = j.nome;
        alterado = true;
        var icone = $('#design [data-campo=icone]');
        if (icone && icone.value) icone.value = '';
        $('.procurar-imagem').open = false;
        mostrarImagens();
        previa();
      })
      .catch(function (err) { alert('A foto não foi usada: ' + err.message); })
      .then(function () { botao.classList.remove('a-carregar'); });
  }
  if (grelha && E.pexels) {
    $('#pexels-ir').addEventListener('click', procurarPexels);
    $('#pexels-q').addEventListener('keydown', function (e) {
      if (e.key === 'Enter') { e.preventDefault(); procurarPexels(); } // não submete o formulário do post
    });
  }

  // ---------- escolher da biblioteca da NEXUS ----------
  var dlg = $('#dlg-biblioteca');
  var TIPO_DO_CAMPO = { foto: 'foto', produto: 'produto', parceiro: 'logo' };
  var TITULO_DO_CAMPO = { foto: 'Fotos da NEXUS', produto: 'Produtos', parceiro: 'Logótipos de parceiros' };
  function usarDaBiblioteca(id, campo, botao) {
    botao.classList.add('a-carregar');
    fetch(E.biblioteca.usar, {
      method: 'POST',
      headers: { 'X-CSRF-TOKEN': E.csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' },
      body: JSON.stringify({ id: id, campo: campo }),
    })
      .then(lerJson)
      .then(function (j) {
        imagens[campo] = j.nome;
        alterado = true;
        if (campo === 'foto') {
          var icone = $('#design [data-campo=icone]');
          if (icone && icone.value) icone.value = '';
        }
        dlg.close();
        mostrarImagens();
        previa();
      })
      .catch(function (err) { alert('A imagem não foi usada: ' + err.message); })
      .then(function () { botao.classList.remove('a-carregar'); });
  }
  function abrirBiblioteca(campo) {
    var grelhaB = $('#dlg-grelha');
    $('#dlg-titulo').textContent = TITULO_DO_CAMPO[campo] || 'Biblioteca';
    grelhaB.innerHTML = '<p class="origem">A carregar…</p>';
    dlg.showModal();
    fetch(E.biblioteca.lista + '?tipo=' + TIPO_DO_CAMPO[campo], { headers: { 'Accept': 'application/json' } })
      .then(lerJson)
      .then(function (j) {
        grelhaB.innerHTML = '';
        if (!j.imagens.length) {
          var p = document.createElement('p');
          p.className = 'origem';
          p.append('Ainda não há imagens deste tipo. ');
          var a = document.createElement('a');
          a.href = E.biblioteca.pagina;
          a.target = '_blank';
          a.textContent = 'Abrir a biblioteca para as adicionar';
          p.appendChild(a);
          grelhaB.appendChild(p);
          return;
        }
        j.imagens.forEach(function (i) {
          var b = document.createElement('button');
          b.type = 'button';
          b.className = 'dlg-item';
          var img = new Image();
          img.src = i.url;
          img.alt = '';
          img.loading = 'lazy';
          var legenda = document.createElement('span');
          legenda.textContent = i.descricao;
          b.appendChild(img);
          b.appendChild(legenda);
          b.addEventListener('click', function () { usarDaBiblioteca(i.id, campo, b); });
          grelhaB.appendChild(b);
        });
      })
      .catch(function (err) { grelhaB.textContent = 'Não foi possível abrir a biblioteca: ' + err.message; });
  }
  if (dlg) {
    $$('.da-biblioteca').forEach(function (b) {
      b.addEventListener('click', function () { abrirBiblioteca(b.dataset.campo); });
    });
    $('#dlg-fechar').addEventListener('click', function () { dlg.close(); });
  }

  previa();
})();
