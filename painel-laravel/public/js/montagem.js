/* Editor dos posts em vídeo: escolher, ordenar e cortar as cenas, com um ensaio ao lado. O vídeo final é feito no servidor. */
(function () {
  'use strict';
  var M = window.MONTAGEM;
  var $ = function (id) { return document.getElementById(id); };
  var form = $('form-post'), lista = $('mt-cenas');
  var itens = {};
  M.itens.forEach(function (i) { itens[i.id] = i; });
  // Uma cena cujo vídeo foi removido da biblioteca não se pode usar: sai logo.
  var cenas = M.dados.cenas.filter(function (c) { return itens[c.id]; });
  var perdidas = M.dados.cenas.length - cenas.length;

  function el(tag, classe, texto) {
    var e = document.createElement(tag);
    if (classe) e.className = classe;
    if (texto != null) e.textContent = texto;
    return e;
  }
  function um(n) { return Math.round(n * 10) / 10; }
  function limita(n, min, max) { return um(Math.min(max, Math.max(min, isFinite(n) ? n : min))); }
  function tempo(s) { s = Math.round(s); return Math.floor(s / 60) + ':' + ('0' + s % 60).slice(-2); }
  function total(item) { return Math.max(1, Math.floor(item.duracao * 10) / 10); }
  function mudou() { form.dispatchEvent(new Event('input', { bubbles: true })); }

  // ---------- as cenas ----------
  function ler() {
    return { cenas: cenas, abertura: $('mt-abertura').value.trim(), fecho: $('mt-fecho').checked,
      musica: $('mt-musica').value ? Number($('mt-musica').value) : null, som: $('mt-som').checked };
  }

  function contas() {
    var d = ler();
    var s = cenas.reduce(function (t, c) { return t + c.duracao; }, 0) + (d.abertura ? M.abertura : 0) + (d.fecho ? M.fecho : 0);
    var demais = s > M.maxSegundos;
    $('mt-total').textContent = cenas.length ? tempo(s) + (demais ? ' · o máximo é ' + tempo(M.maxSegundos) : '') : '';
    $('mt-total').classList.toggle('demais', demais);
    $('mt-vazio').hidden = cenas.length > 0;
    $('mt-tocar').disabled = !cenas.length;
    $('mt-adicionar').disabled = cenas.length >= M.maxCenas;
    $('mt-adicionar').textContent = cenas.length >= M.maxCenas ? 'Já tem o máximo de ' + M.maxCenas + ' cenas' : '+ Adicionar vídeos ou fotos';
    $('btn-guardar').disabled = demais || aMontar;
    if (M.ia) $('mt-ia').hidden = !cenas.length;
    $('montagem-json').value = JSON.stringify(d);
  }

  var aMontar = false; // a IA está a preparar uma proposta
  function campo(rotulo, input, sufixo) {
    var l = el('label', 'mt-campo', rotulo);
    var caixa = el('span', 'mt-numero');
    caixa.appendChild(input);
    if (sufixo) caixa.appendChild(el('i', '', sufixo));
    l.appendChild(caixa);
    return l;
  }
  function numero(valor, max) {
    var i = el('input');
    i.type = 'number'; i.step = '0.1'; i.min = '0'; i.max = max; i.value = valor;
    return i;
  }
  function botao(texto, titulo, faz, desligado) {
    var b = el('button', 'mt-botao', texto);
    b.type = 'button'; b.title = titulo; b.setAttribute('aria-label', titulo); b.disabled = !!desligado;
    b.addEventListener('click', faz);
    return b;
  }

  function desenha() {
    lista.innerHTML = '';
    cenas.forEach(function (c, n) {
      var item = itens[c.id], li = el('li', 'mt-cena');
      li.draggable = true;

      var foto = el('button', 'mt-miniatura');
      foto.type = 'button'; foto.title = 'Ver esta cena'; foto.setAttribute('aria-label', 'Ver a cena ' + (n + 1));
      var img = el('img'); img.src = item.miniatura; img.alt = ''; img.draggable = false;
      foto.appendChild(img);
      foto.appendChild(el('span', 'mt-ordem', n + 1));
      foto.addEventListener('click', function () { mostra(n); });
      li.appendChild(foto);

      var corpo = el('div', 'mt-corpo');
      var nome = el('b', 'mt-nome', item.descricao);
      nome.title = item.descricao;
      corpo.appendChild(nome);

      var tempos = el('div', 'mt-tempos');
      var inicio, fim;
      if (item.video) {
        inicio = numero(c.inicio, total(item));
        fim = numero(um(c.inicio + c.duracao), total(item));
        tempos.appendChild(campo('Começa', inicio, 's'));
        tempos.appendChild(campo('Acaba', fim, 's'));
        var acerta = function (e) {
          var i = limita(parseFloat(inicio.value), 0, total(item) - 1);
          var f = limita(parseFloat(fim.value), 1, total(item));
          if (f - i < 1) { if (e.target === inicio) f = um(i + 1); else i = um(f - 1); }
          c.inicio = i; c.duracao = um(f - i);
          inicio.value = i; fim.value = f;
          contas(); mostra(n);
        };
        inicio.addEventListener('change', acerta);
        fim.addEventListener('change', acerta);
        tempos.appendChild(el('small', '', 'de ' + total(item) + ' s'));
      } else {
        var dura = numero(c.duracao, M.maxFoto);
        dura.addEventListener('change', function () {
          c.duracao = limita(parseFloat(dura.value), 1, M.maxFoto);
          dura.value = c.duracao;
          contas(); mostra(n);
        });
        tempos.appendChild(campo('Dura', dura, 's'));
      }
      var quadro = el('select');
      Object.keys(M.enquadramentos).forEach(function (k) {
        var o = el('option', '', M.enquadramentos[k]);
        o.value = k; o.selected = k === c.enquadramento;
        quadro.appendChild(o);
      });
      quadro.addEventListener('change', function () { c.enquadramento = quadro.value; contas(); mostra(n); });
      var enq = campo('Enquadramento', quadro);
      enq.classList.add('mt-enquadramento');
      tempos.appendChild(enq);
      corpo.appendChild(tempos);

      var frase = el('input', 'mt-texto');
      frase.type = 'text'; frase.maxLength = M.maxTexto; frase.placeholder = 'Frase por cima (opcional)'; frase.value = c.texto;
      frase.setAttribute('aria-label', 'Frase da cena ' + (n + 1));
      frase.addEventListener('focus', function () { if (atual !== n) mostra(n); });
      frase.addEventListener('input', function () { c.texto = frase.value; contas(); poeFrase(c.texto); });
      corpo.appendChild(frase);
      li.appendChild(corpo);

      var acoes = el('div', 'mt-acoes');
      acoes.appendChild(botao('↑', 'Passar a cena ' + (n + 1) + ' para cima', function () { move(n, n - 1); }, n === 0));
      acoes.appendChild(botao('↓', 'Passar a cena ' + (n + 1) + ' para baixo', function () { move(n, n + 1); }, n === cenas.length - 1));
      acoes.appendChild(botao('×', 'Tirar a cena ' + (n + 1), function () { cenas.splice(n, 1); mudou(); desenha(); mostra(Math.min(n, cenas.length - 1)); }));
      li.appendChild(acoes);

      // arrastar para mudar a ordem (nos campos não: aí o rato escolhe texto)
      li.addEventListener('mousedown', function (e) { li.draggable = !e.target.closest('input, select'); });
      li.addEventListener('dragstart', function (e) { arrastada = n; li.classList.add('a-arrastar'); e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', ''); });
      li.addEventListener('dragend', function () { arrastada = null; li.classList.remove('a-arrastar'); });
      li.addEventListener('dragover', function (e) { if (arrastada !== null) { e.preventDefault(); li.classList.add('a-largar'); } });
      li.addEventListener('dragleave', function () { li.classList.remove('a-largar'); });
      li.addEventListener('drop', function (e) { e.preventDefault(); li.classList.remove('a-largar'); if (arrastada !== null && arrastada !== n) move(arrastada, n); });
      lista.appendChild(li);
    });
    contas();
    marca();
  }
  var arrastada = null;
  function move(de, para) {
    cenas.splice(para, 0, cenas.splice(de, 1)[0]);
    mudou(); desenha(); mostra(para);
  }
  function marca() {
    Array.prototype.forEach.call(lista.children, function (li, i) { li.classList.toggle('ativa', i === atual); });
  }

  // ---------- o ensaio ----------
  var palco = $('mt-palco'), video = palco.querySelector('video'), imagem = palco.querySelector(':scope > img');
  var cartao = palco.querySelector('.mt-cartao'), frase = palco.querySelector('.mt-frase');
  var atual = -1, corrida = null, relogio = null, musica = new Audio();

  function tamanho(t) { return t.length <= 20 ? 'grande' : t.length <= 45 ? 'media' : 'pequena'; } // como no servidor
  function poeFrase(t) {
    frase.hidden = !t.trim();
    frase.firstElementChild.textContent = t;
    frase.dataset.tamanho = tamanho(t);
  }
  function limpaPalco() {
    clearTimeout(relogio);
    video.pause();
    video.hidden = imagem.hidden = cartao.hidden = true;
    poeFrase('');
    palco.querySelector('.mt-palco-vazio').hidden = true;
  }
  function poeCartao(texto, classe) {
    limpaPalco();
    cartao.hidden = false;
    cartao.className = 'mt-cartao ' + classe;
    cartao.dataset.tamanho = tamanho(texto);
    cartao.querySelector('span').textContent = texto;
  }
  function poeCena(n) {
    var c = cenas[n], item = itens[c.id];
    limpaPalco();
    atual = n; marca();
    var m = item.video ? video : imagem;
    m.hidden = false;
    m.className = 'q-' + c.enquadramento;
    poeFrase(c.texto);
    if (!item.video) { imagem.src = item.url; return; }
    video.muted = !$('mt-som').checked || !corrida;
    if (video.dataset.id !== String(item.id)) { video.src = item.url; video.dataset.id = item.id; }
    video.currentTime = c.inicio;
    video.play().catch(function () {});
  }
  // Uma cena só: repete-se até se escolher outra coisa.
  function mostra(n) {
    para();
    if (n < 0 || !cenas[n]) { limpaPalco(); atual = -1; palco.querySelector('.mt-palco-vazio').hidden = false; return; }
    vista('ensaio');
    poeCena(n);
  }
  video.addEventListener('timeupdate', function () {
    var c = cenas[atual];
    if (!corrida && c && !video.hidden && video.currentTime >= c.inicio + c.duracao) video.currentTime = c.inicio;
  });

  function para() {
    clearTimeout(relogio);
    musica.pause();
    corrida = null;
    $('mt-tocar').textContent = '▶ Ver tudo seguido';
  }
  function toca() {
    var d = ler(), passos = [];
    if (d.abertura) passos.push([M.abertura, function () { poeCartao(d.abertura, 'abertura'); }]);
    cenas.forEach(function (c, n) { passos.push([c.duracao, function () { poeCena(n); }]); });
    if (d.fecho) passos.push([M.fecho, function () { poeCartao('We make IT for you', 'fecho'); }]);
    corrida = passos;
    $('mt-tocar').textContent = '■ Parar';
    var url = $('mt-musica').selectedOptions[0].dataset.url;
    if (url) { musica.src = url; musica.loop = true; musica.volume = d.som ? 0.35 : 1; musica.play().catch(function () {}); }
    (function segue(i) {
      if (corrida !== passos) return;
      if (i >= passos.length) { para(); video.pause(); return; }
      passos[i][1]();
      relogio = setTimeout(function () { segue(i + 1); }, passos[i][0] * 1000);
    })(0);
  }
  $('mt-tocar').addEventListener('click', function () { if (corrida) { para(); video.pause(); } else toca(); });

  function vista(qual) {
    document.querySelectorAll('[data-vista]').forEach(function (v) { v.hidden = v.dataset.vista !== qual; });
    document.querySelectorAll('[data-mt-vista]').forEach(function (b) { b.classList.toggle('ativo', b.dataset.mtVista === qual); });
    var final = document.querySelector('.editor-lado .mt-final');
    if (qual !== 'final' && final) final.pause();
    if (qual === 'final') { para(); video.pause(); }
  }
  document.querySelectorAll('[data-mt-vista]').forEach(function (b) { b.addEventListener('click', function () { vista(b.dataset.mtVista); }); });

  ['mt-abertura', 'mt-fecho', 'mt-musica', 'mt-som'].forEach(function (id) { $(id).addEventListener('input', contas); });
  $('mt-abertura').addEventListener('input', function () {
    para(); vista('ensaio');
    if (this.value.trim()) poeCartao(this.value, 'abertura'); else mostra(0);
  });

  // ---------- escolher da biblioteca ----------
  var dlg = $('mt-dialogo'), grelha = $('mt-escolher'), tipo = 'video', escolhidos = [], tudo = null;
  function quantos() {
    var n = escolhidos.length, livres = M.maxCenas - cenas.length;
    $('mt-quantos').textContent = n ? n + (n === 1 ? ' escolhido' : ' escolhidos') + (n >= livres ? ' (é o máximo)' : '') : 'Clique pela ordem em que devem aparecer.';
    $('mt-juntar').disabled = !n;
  }
  function desenhaGrelha() {
    grelha.innerHTML = '';
    var doTipo = tudo.filter(function (i) { return i.video === (tipo === 'video'); });
    if (!doTipo.length) grelha.appendChild(el('p', 'mt-nada', tipo === 'video' ? 'Ainda não há vídeos na biblioteca. Carregue-os na ligação em cima e volte aqui.' : 'Ainda não há fotos na biblioteca.'));
    doTipo.forEach(function (i) {
      var b = el('button', 'mt-opcao'), pos = escolhidos.indexOf(i.id);
      b.type = 'button'; b.disabled = !i.pronto; b.setAttribute('aria-pressed', pos >= 0);
      var caixa = el('span', 'mt-opcao-foto');
      if (i.pronto) { var img = el('img'); img.src = i.miniatura; img.alt = ''; img.loading = 'lazy'; caixa.appendChild(img); }
      else caixa.appendChild(el('small', '', 'A preparar o vídeo…'));
      if (i.video && i.pronto) caixa.appendChild(el('span', 'bib-duracao', tempo(Math.max(1, i.duracao))));
      if (pos >= 0) caixa.appendChild(el('span', 'mt-ordem', pos + 1));
      b.appendChild(caixa);
      b.appendChild(el('span', 'mt-opcao-nome', i.descricao));
      b.addEventListener('click', function () {
        var p = escolhidos.indexOf(i.id);
        if (p >= 0) escolhidos.splice(p, 1);
        else if (escolhidos.length < M.maxCenas - cenas.length) escolhidos.push(i.id);
        var topo = grelha.scrollTop;
        desenhaGrelha(); grelha.scrollTop = topo;
      });
      grelha.appendChild(b);
    });
    quantos();
  }
  function carrega() {
    return fetch(M.biblioteca, { headers: { 'Accept': 'application/json' } }).then(function (r) {
      if (!r.ok) throw new Error();
      return r.json();
    }).then(function (j) {
      tudo = j.itens;
      tudo.forEach(function (i) { if (i.pronto) itens[i.id] = i; });
      if (dlg.open) desenhaGrelha();
    }).catch(function () { if (!tudo) grelha.textContent = 'Não consegui abrir a biblioteca. Feche e tente outra vez.'; });
  }
  $('mt-adicionar').addEventListener('click', function () {
    para(); video.pause();
    escolhidos = [];
    grelha.textContent = 'A abrir a biblioteca…';
    quantos();
    dlg.showModal();
    carrega();
  });
  // Ao voltar do separador onde se carregaram vídeos novos (ou enquanto um está a ser preparado), a lista atualiza-se.
  window.addEventListener('focus', function () { if (dlg.open) carrega(); });
  setInterval(function () { if (dlg.open && !document.hidden && tudo && tudo.some(function (i) { return !i.pronto; })) carrega(); }, 6000);
  document.querySelectorAll('[data-mt-tipo]').forEach(function (b) {
    b.addEventListener('click', function () {
      tipo = b.dataset.mtTipo;
      document.querySelectorAll('[data-mt-tipo]').forEach(function (x) { x.classList.toggle('ativo', x === b); });
      if (tudo) desenhaGrelha();
    });
  });
  dlg.querySelector('[data-mt-fechar]').addEventListener('click', function () { dlg.close(); });
  dlg.addEventListener('click', function (e) { if (e.target === dlg) dlg.close(); });
  $('mt-juntar').addEventListener('click', function () {
    var primeira = cenas.length;
    escolhidos.forEach(function (id) {
      var i = itens[id];
      cenas.push({ id: id, inicio: 0, duracao: i.video ? Math.min(4, total(i)) : 3, texto: '', enquadramento: 'centro' });
    });
    dlg.close();
    mudou(); desenha(); mostra(primeira);
  });

  // ---------- a IA monta: preenche o editor com uma proposta; só fica guardada com "Guardar" ----------
  function poe(m) {
    cenas = m.cenas.filter(function (c) { return itens[c.id]; });
    $('mt-abertura').value = m.abertura;
    mudou(); desenha(); mostra(0);
  }
  if (M.ia) {
    var montar = $('mt-ia-montar'), estado = $('mt-ia-estado'), voltar = $('mt-ia-desfazer'), anterior = null;
    var trava = function (sim) {
      aMontar = sim;
      montar.disabled = sim;
      montar.textContent = sim ? 'A montar…' : 'Montar';
      // enquanto a IA trabalha não se mexe nas cenas: a proposta é sobre as que ela recebeu
      lista.inert = sim; $('mt-abertura').disabled = sim;
      contas();
      if (sim) $('mt-adicionar').disabled = true;
    };
    montar.addEventListener('click', function () {
      var antes = JSON.parse(JSON.stringify(ler()));
      trava(true);
      voltar.hidden = true;
      estado.textContent = 'A IA está a ver os vídeos. Costuma demorar até um minuto.';
      fetch(M.ia, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': window.EDITOR.csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' },
        body: JSON.stringify({ montagem: antes, pedido: $('mt-ia-pedido').value, segundos: Number($('mt-ia-segundos').value), nome: form.elements.title.value })
      }).then(function (r) {
        return r.json().catch(function () { return {}; }).then(function (j) {
          if (!r.ok || !j.montagem) throw new Error(r.status === 419 || r.status === 401 ? 'a sessão terminou. Atualize a página.' : (j.message || 'erro ' + r.status));
          return j;
        });
      }).then(function (j) {
        trava(false);
        anterior = antes;
        poe(j.montagem);
        voltar.hidden = false;
        estado.textContent = 'Pronto. Reveja no ensaio e guarde.'
          + (j.frases ? '' : ' As frases não puderam ser revistas: ficaram as que tinha.')
          + (j.fora.length ? ' Ficou de fora: ' + j.fora.join('; ') + '.' : '');
      }).catch(function (e) { trava(false); estado.textContent = 'Não foi possível: ' + e.message; });
    });
    voltar.addEventListener('click', function () {
      poe(anterior);
      voltar.hidden = true;
      estado.textContent = 'Montagem anterior reposta.';
    });
    $('mt-ia-pedido').addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); if (!aMontar) montar.click(); } });
  }
  // "Escrever com IA" na legenda (editor.js): o que se vê e se lê no vídeo
  window.EDITOR.contexto = function () {
    return { titulo: $('mt-abertura').value, texto: ('Vídeo com: ' + cenas.map(function (c) { return c.texto || itens[c.id].descricao; }).join('; ')).slice(0, 600) };
  };

  // ---------- o vídeo a ser feito no servidor ----------
  var porGuardar = false;
  form.addEventListener('input', function () { porGuardar = true; });
  form.addEventListener('submit', contas);
  if (M.estado) {
    setInterval(function () {
      if (document.hidden) return;
      fetch(M.estado, { headers: { 'Accept': 'application/json' } }).then(function (r) { return r.ok ? r.json() : null; }).then(function (j) {
        if (!j || j.estado === 'a_fazer') return;
        if (!porGuardar) return location.reload();
        // Com alterações por guardar não se recarrega: perdiam-se.
        var espera = document.querySelector('.mt-espera');
        if (espera) espera.textContent = 'O vídeo ficou pronto, mas tem alterações por guardar. Guarde para o fazer de novo.';
        M.estado = null;
      }).catch(function () {});
    }, 5000);
  }

  desenha();
  if (perdidas) $('mt-total').textContent += ' · ' + (perdidas === 1 ? '1 cena saiu' : perdidas + ' cenas saíram') + ' porque já não está na biblioteca';
  if (cenas.length) { poeCena(0); video.pause(); }
  if (M.final) vista('final');
})();
