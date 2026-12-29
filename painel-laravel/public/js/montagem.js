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
  var variacao = M.dados.variacao || 0;
  function ler() {
    return { cenas: cenas, abertura: $('mt-abertura').value.trim(), fecho: $('mt-fecho').checked,
      musica: $('mt-musica').value ? Number($('mt-musica').value) : null, som: $('mt-som').checked, estilo: estilo(), ritmo: $('mt-ritmo').checked, variacao: variacao };
  }

  function contas() {
    var d = ler();
    var s = window.MontagemMotor.linha(M, d, itens, ritmo()).total / 30;
    var demais = s > M.maxSegundos;
    $('mt-total').textContent = cenas.length ? tempo(s) + (demais ? ' · o máximo é ' + tempo(M.maxSegundos) : '') : '';
    $('mt-total').classList.toggle('demais', demais);
    $('mt-comprido').hidden = s <= M.segundosReels || demais;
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
          var i = limita(parseFloat(inicio.value), 0, total(item) - M.minCena);
          var f = limita(parseFloat(fim.value), M.minCena, total(item));
          if (f - i < M.minCena) { if (e.target === inicio) f = um(i + M.minCena); else i = um(f - M.minCena); }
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
          c.duracao = limita(parseFloat(dura.value), M.minCena, M.maxFoto);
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
      if (!M.estilos[estilo()].quadro) { quadro.disabled = true; quadro.title = 'Neste estilo é o próprio estilo que recorta as imagens'; }
      quadro.addEventListener('change', function () { c.enquadramento = quadro.value; contas(); mostra(n); });
      var enq = campo('Enquadramento', quadro);
      enq.classList.add('mt-enquadramento');
      tempos.appendChild(enq);
      corpo.appendChild(tempos);

      var frase = el('input', 'mt-texto');
      frase.type = 'text'; frase.maxLength = M.maxTexto; frase.placeholder = 'Frase por cima (opcional)'; frase.value = c.texto;
      frase.setAttribute('aria-label', 'Frase da cena ' + (n + 1));
      frase.addEventListener('focus', function () { if (atual !== n) mostra(n); });
      frase.addEventListener('input', function () { c.texto = frase.value; contas(); mostra(n, true); });
      frase.addEventListener('change', function () { mostra(n); });
      var linha = el('div', 'mt-frase');
      linha.appendChild(frase);
      linha.appendChild(botaoAutocolante(c, n));
      if (c.autocolante) {
        var canto = el('select');
        canto.setAttribute('aria-label', 'Onde aparece o autocolante da cena ' + (n + 1));
        Object.keys(M.cantos).forEach(function (k) {
          var o = el('option', '', M.cantos[k]);
          o.value = k; o.selected = k === c.canto;
          canto.appendChild(o);
        });
        canto.addEventListener('change', function () { c.canto = canto.value; contas(); mostra(n); });
        linha.appendChild(canto);
      }
      corpo.appendChild(linha);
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

  // ---------- os autocolantes animados ----------
  var dlgAutocolante = $('mt-autocolantes'), cenaDoAutocolante = null;
  function botaoAutocolante(c, n) {
    var a = M.autocolantes[c.autocolante], b = el('button', 'chip mt-por');
    b.type = 'button';
    if (a) {
      var i = el('i', 'mt-autocolante');
      i.style.setProperty('--n', Object.keys(M.autocolantes).indexOf(c.autocolante));
      b.appendChild(i);
      b.title = 'Mudar ou tirar o autocolante';
    }
    b.appendChild(document.createTextNode(a ? a.nome : '+ Autocolante'));
    b.addEventListener('click', function () {
      cenaDoAutocolante = n;
      dlgAutocolante.querySelectorAll('[data-autocolante]').forEach(function (x) { x.setAttribute('aria-pressed', x.dataset.autocolante === (c.autocolante || '')); });
      dlgAutocolante.showModal();
    });
    return b;
  }
  dlgAutocolante.addEventListener('click', function (e) {
    var b = e.target.closest('[data-autocolante]'), c = cenas[cenaDoAutocolante];
    if (b && c) {
      if (b.dataset.autocolante) { c.autocolante = b.dataset.autocolante; c.canto = c.canto || Object.keys(M.cantos)[0]; } else { delete c.autocolante; delete c.canto; }
      mudou(); desenha(); mostra(cenaDoAutocolante);
    }
    if (b || e.target === dlgAutocolante || e.target.closest('[data-mt-fechar]')) dlgAutocolante.close();
  });

  // ---------- o ensaio (montagem-ensaio.js) ----------
  var palco = $('mt-palco'), ensaio = window.EnsaioMontagem.palco(palco, M, itens), atual = -1, corrida = false;

  function estilo() { return form.querySelector('input[name=mt-estilo]:checked').value; }
  function ritmo() {
    var o = $('mt-musica').selectedOptions[0];
    return $('mt-ritmo').checked && o && o.dataset.ritmo ? JSON.parse(o.dataset.ritmo) : null;
  }
  function vazio(sim) { palco.querySelector('.mt-palco-vazio').hidden = !sim; }
  // Uma cena só: repete-se até se escolher outra coisa (ou fica parada, enquanto se escreve a frase).
  function mostra(n, parada) {
    para();
    if (n < 0 || !cenas[n]) { ensaio.vazio(); atual = -1; vazio(true); return; }
    vista('ensaio'); vazio(false);
    atual = n; marca();
    ensaio.parte(ler(), ritmo(), n, parada);
  }
  function para() {
    ensaio.para();
    corrida = false;
    $('mt-tocar').textContent = '▶ Ver tudo seguido';
  }
  function toca() {
    para(); vista('ensaio'); vazio(false);
    corrida = true;
    $('mt-tocar').textContent = '■ Parar';
    ensaio.tudo(ler(), ritmo(), $('mt-musica').selectedOptions[0].dataset.url, function (p) {
      atual = p && p.tipo === 'cena' ? p.cena : -1; marca();
    }, para);
  }
  $('mt-tocar').addEventListener('click', function () { if (corrida) para(); else toca(); });

  function vista(qual) {
    document.querySelectorAll('[data-vista]').forEach(function (v) { v.hidden = v.dataset.vista !== qual; });
    document.querySelectorAll('[data-mt-vista]').forEach(function (b) { b.classList.toggle('ativo', b.dataset.mtVista === qual); });
    var final = document.querySelector('.editor-lado .mt-final');
    if (qual !== 'final' && final) final.pause();
    if (qual === 'final') para();
  }
  document.querySelectorAll('[data-mt-vista]').forEach(function (b) { b.addEventListener('click', function () { vista(b.dataset.mtVista); }); });

  ['mt-abertura', 'mt-fecho', 'mt-musica', 'mt-som', 'mt-ritmo'].forEach(function (id) { $(id).addEventListener('input', contas); });
  // Mudar de estilo muda também o tempo das fotos em que ninguém mexeu.
  var estiloAntes = estilo();
  form.querySelectorAll('input[name=mt-estilo]').forEach(function (r) {
    r.addEventListener('change', function () {
      cenas.forEach(function (c) { if (!itens[c.id].video && c.duracao === M.estilos[estiloAntes].foto) c.duracao = M.estilos[r.value].foto; });
      estiloAntes = r.value;
      desenha();
      if (cenas.length) toca();
    });
  });
  $('mt-baralhar').addEventListener('click', function () {
    variacao = (variacao + 1) % M.variacoes;
    mudou(); contas();
    if (cenas.length) toca();
  });
  $('mt-abertura').addEventListener('input', function () {
    if (!this.value.trim()) return mostra(0);
    para(); vista('ensaio'); vazio(false);
    ensaio.parte(ler(), ritmo(), 'abertura', true);
  });
  $('mt-abertura').addEventListener('change', function () { if (this.value.trim()) ensaio.parte(ler(), ritmo(), 'abertura'); });

  // ---------- escolher da biblioteca ----------
  var dlg = $('mt-dialogo'), grelha = $('mt-escolher'), tipo = 'video', escolhidos = [], tudo = null;
  var aEnviar = false, aEspera = []; // ficheiros a subir; vídeos carregados agora que ainda estão a ser preparados
  function quantos() {
    var n = escolhidos.length, livres = M.maxCenas - cenas.length;
    $('mt-quantos').textContent = n ? n + (n === 1 ? ' escolhido' : ' escolhidos') + (n >= livres ? ' (é o máximo)' : '') : aEspera.length ? '' : 'Clique pela ordem em que devem aparecer.';
    if (aEspera.length) $('mt-quantos').textContent += (n ? ' · ' : '') + (aEspera.length === 1 ? '1 vídeo a ser preparado' : aEspera.length + ' vídeos a serem preparados') + ': espere um ou dois minutos.';
    $('mt-juntar').disabled = !n || aEnviar;
  }
  function desenhaGrelha() {
    grelha.innerHTML = '';
    var doTipo = tudo.filter(function (i) { return i.video === (tipo === 'video'); });
    if (!doTipo.length) grelha.appendChild(el('p', 'mt-nada', (tipo === 'video' ? 'Ainda não há vídeos.' : 'Ainda não há fotos.') + ' Use “Carregar do computador”.'));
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
      // Um vídeo acabado de carregar fica escolhido assim que está pronto.
      aEspera = aEspera.filter(function (id) {
        if (!itens[id]) return tudo.some(function (i) { return i.id === id; });
        if (escolhidos.indexOf(id) < 0 && escolhidos.length < M.maxCenas - cenas.length) escolhidos.push(id);
        return false;
      });
      if (dlg.open) desenhaGrelha();
    }).catch(function () { if (!tudo) grelha.textContent = 'Não consegui abrir a biblioteca. Feche e tente outra vez.'; });
  }
  $('mt-adicionar').addEventListener('click', function () {
    para();
    escolhidos = []; aEspera = [];
    mostraErro('');
    grelha.textContent = 'A abrir a biblioteca…';
    quantos();
    dlg.showModal();
    // sem vídeos, mostra logo as fotos
    carrega().then(function () { if (tudo && tipo === 'video' && !tudo.some(function (i) { return i.video; }) && tudo.length) mudaTipo('foto'); });
  });
  // Ao voltar do separador onde se carregaram vídeos novos (ou enquanto um está a ser preparado), a lista atualiza-se.
  window.addEventListener('focus', function () { if (dlg.open) carrega(); });
  setInterval(function () { if (dlg.open && !document.hidden && tudo && tudo.some(function (i) { return !i.pronto; })) carrega(); }, 6000);
  function mudaTipo(t) {
    tipo = t;
    document.querySelectorAll('[data-mt-tipo]').forEach(function (x) { x.classList.toggle('ativo', x.dataset.mtTipo === t); });
    if (tudo) desenhaGrelha();
  }
  document.querySelectorAll('[data-mt-tipo]').forEach(function (b) {
    b.addEventListener('click', function () { mudaTipo(b.dataset.mtTipo); });
  });
  dlg.querySelector('[data-mt-fechar]').addEventListener('click', function () { dlg.close(); });
  dlg.addEventListener('click', function (e) { if (e.target === dlg && !aEnviar) dlg.close(); });
  dlg.addEventListener('cancel', function (e) { if (aEnviar) e.preventDefault(); });
  function junta() {
    var primeira = cenas.length;
    escolhidos.forEach(function (id) {
      var i = itens[id];
      var foto = M.estilos[estilo()].foto;
      // o que é deitado mostra-se inteiro, numa moldura: cortado para o ecrã ao alto perdia-se quase tudo
      cenas.push({ id: id, inicio: 0, duracao: i.video ? Math.min(um(foto * 1.5), total(i)) : foto, texto: '', enquadramento: i.razao > 1 ? 'inteiro' : 'centro' });
    });
    dlg.close();
    mudou(); desenha(); mostra(primeira);
  }
  $('mt-juntar').addEventListener('click', junta);

  // ---------- carregar do computador ----------
  var ficheiros = $('mt-ficheiros'), envio = $('mt-envio');
  function eVideo(f) { return /^video\//.test(f.type) || /\.(mp4|mov|m4v|webm|3gp)$/i.test(f.name); }
  function mostraErro(t) { $('mt-envio-erro').textContent = t; $('mt-envio-erro').hidden = !t; }
  // A descrição vem do nome do ficheiro; os nomes das câmaras ("IMG_2034", "WhatsApp Image…") não dizem nada: fica o nome do post.
  function descreve(f) {
    var nome = f.name.replace(/\.[^.]+$/, '').replace(/[_\-.]+/g, ' ').replace(/\s+/g, ' ').trim();
    var palavras = nome.replace(/\b(img|dsc|dscn|dscf|pxl|vid|mov|mvi|whatsapp|image|imagem|video|photo|foto|screenshot|captura|at)\b/gi, '');
    return (/[a-zà-ú]{3}/i.test(palavras) ? nome : form.elements.title.value.trim() || 'Post em vídeo').slice(0, 300);
  }
  function enviaFoto(f) {
    var fd = new FormData();
    fd.append('tipo', 'foto');
    fd.append('descricao', descreve(f));
    fd.append('ficheiros[]', f);
    return fetch(M.enviarFoto, { method: 'POST', body: fd, headers: { 'X-CSRF-TOKEN': window.EDITOR.csrf, 'Accept': 'application/json' } }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) {
        if (r.ok && j.ids) return j.ids[0];
        throw new Error(r.status === 419 || r.status === 401 ? 'A sessão terminou. Atualize a página e entre outra vez.' : (j.errors ? j.errors[Object.keys(j.errors)[0]][0] : j.message || 'O servidor respondeu com o erro ' + r.status + '.'));
      });
    });
  }
  $('mt-carregar').addEventListener('click', function () { ficheiros.click(); });
  ficheiros.addEventListener('change', function () {
    var livres = M.maxCenas - cenas.length - escolhidos.length - aEspera.length;
    var todos = Array.prototype.slice.call(ficheiros.files), lista = todos.slice(0, Math.max(0, livres)), erros = [];
    ficheiros.value = '';
    if (!todos.length) return;
    if (todos.length > lista.length) erros.push('O vídeo leva no máximo ' + M.maxCenas + ' cenas: ' + (lista.length ? 'só entraram os primeiros ' + lista.length + ' ficheiros.' : 'não cabem mais.'));
    var peso = lista.reduce(function (s, f) { return s + f.size; }, 0) || 1, feito = 0, fotos = 0;
    var trava = function (sim) {
      aEnviar = sim;
      envio.hidden = !sim;
      $('mt-carregar').disabled = sim;
      dlg.querySelector('[data-mt-fechar]').disabled = sim;
      quantos();
    };
    mostraErro('');
    trava(true);
    lista.reduce(function (antes, f, n) {
      return antes.then(function () {
        var avanca = function (bytes) {
          var pct = Math.min(100, Math.floor((feito + bytes) / peso * 100));
          envio.querySelector('progress').value = pct;
          envio.querySelector('span').textContent = 'A carregar ' + (n + 1) + ' de ' + lista.length + ' · ' + pct + '%';
        };
        avanca(0);
        var v = eVideo(f), max = v ? M.maxBytesVideo : 20 * 1024 * 1024;
        var pedido = f.size > max ? Promise.reject(new Error('tem mais de ' + max / 1024 / 1024 + ' MB.'))
          : v ? window.enviarVideo({ url: M.enviarVideo, csrf: window.EDITOR.csrf, bocado: M.bocado }, f, descreve(f), avanca) : enviaFoto(f);
        return pedido.then(function (id) { if (v) aEspera.push(id); else { escolhidos.push(id); fotos++; } })
          .catch(function (e) { erros.push(f.name + ': ' + e.message); })
          .then(function () { feito += f.size; });
      });
    }, Promise.resolve()).then(carrega).then(function () {
      escolhidos = escolhidos.filter(function (id) { return itens[id]; });
      trava(false);
      mostraErro(erros.join(' '));
      if (fotos && !aEspera.length && !erros.length) return junta(); // só fotos: entram logo na montagem
      if (aEspera.length || fotos) mudaTipo(aEspera.length ? 'video' : 'foto');
    });
  });
  window.addEventListener('beforeunload', function (e) { if (aEnviar) { e.preventDefault(); e.returnValue = ''; } });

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
  if (cenas.length) mostra(0, true);
  if (M.final) vista('final');
})();
