// Biblioteca: arrastar e largar, miniaturas do que vai ser enviado, envio dos vídeos aos bocados e janela para os ver.
(function () {
  'use strict';
  var B = window.BIB;
  var $ = function (id) { return document.getElementById(id); };
  var form = $('bib-adicionar'), zona = $('bib-largar'), input = $('bib-ficheiros'), lista = $('bib-escolhidas');
  var descricao = $('bib-descricao'), erro = $('bib-erro'), progresso = $('bib-progresso');
  var botao = form.querySelector('.bib-guardar');
  var MAX = 20;
  var aEnviar = false;

  function tipo() { return form.querySelector('input[name=tipo]:checked').value; }
  // Alguns browsers não dizem o tipo dos .mov: nesse caso conta a extensão. O servidor confirma sempre pelo conteúdo.
  function eVideo(f) { return /^video\//.test(f.type) || /\.(mp4|mov|m4v|webm|3gp)$/i.test(f.name); }
  function mostraErro(t) { erro.textContent = t || ''; erro.hidden = !t; }

  function mudaTipo() {
    var r = form.querySelector('input[name=tipo]:checked'), v = r.value === 'video';
    descricao.placeholder = r.dataset.exemplo;
    input.accept = v ? 'video/mp4,video/quicktime,video/webm,video/3gpp,.mp4,.mov,.m4v,.webm,.3gp' : 'image/png,image/jpeg,image/webp';
    $('bib-limites').textContent = v ? 'até ' + MAX + ' vídeos, máx. ' + B.maxMb + ' MB e ' + B.maxMin + ' minutos cada' : 'até 20 imagens, máx. 20 MB cada';
    $('bib-largar-titulo').textContent = v ? 'Arraste os vídeos para aqui' : 'Arraste as imagens para aqui';
    $('bib-largar-tipos').textContent = 'ou clique para escolher · ' + (v ? 'MP4, MOV ou WEBM' : 'PNG, JPG ou WEBP');
    $('bib-descreva').textContent = v ? 'para o encontrar mais tarde: o que é, onde e quando' : 'a IA lê isto para escolher a imagem certa: seja concreto';
  }

  function mostra() {
    var ficheiros = Array.prototype.slice.call(input.files || []);
    var videos = ficheiros.filter(eVideo).length;
    mostraErro('');
    // Largar vídeos com "Foto" escolhido (ou o contrário) muda o tipo sozinho.
    if (ficheiros.length && videos === ficheiros.length && tipo() !== 'video') {
      form.querySelector('input[name=tipo][value=video]').checked = true;
      mudaTipo();
    } else if (ficheiros.length && !videos && tipo() === 'video') {
      form.querySelector('input[name=tipo][value=foto]').checked = true;
      mudaTipo();
    }
    lista.querySelectorAll('img, video').forEach(function (m) { URL.revokeObjectURL(m.src); });
    lista.innerHTML = '';
    lista.hidden = !ficheiros.length;
    zona.classList.toggle('com-ficheiros', ficheiros.length > 0);
    ficheiros.slice(0, MAX).forEach(function (f) {
      var fig = document.createElement('figure');
      var m = document.createElement(eVideo(f) ? 'video' : 'img');
      if (eVideo(f)) { m.muted = true; m.preload = 'metadata'; } else { m.alt = ''; }
      m.src = URL.createObjectURL(f);
      var nome = document.createElement('figcaption');
      nome.textContent = f.name;
      fig.appendChild(m);
      fig.appendChild(nome);
      lista.appendChild(fig);
    });
    if (ficheiros.length) {
      var total = document.createElement('p'), n = ficheiros.length;
      total.textContent = videos === n ? (n === 1 ? '1 vídeo escolhido' : n + ' vídeos escolhidos')
        : videos ? n + ' ficheiros escolhidos' : (n === 1 ? '1 imagem escolhida' : n + ' imagens escolhidas');
      lista.prepend(total);
    }
  }

  input.addEventListener('change', mostra);
  ['dragenter', 'dragover'].forEach(function (ev) {
    zona.addEventListener(ev, function (e) { e.preventDefault(); zona.classList.add('a-largar'); });
  });
  ['dragleave', 'drop'].forEach(function (ev) {
    zona.addEventListener(ev, function () { zona.classList.remove('a-largar'); });
  });
  zona.addEventListener('drop', function (e) {
    e.preventDefault();
    if (!aEnviar && e.dataTransfer && e.dataTransfer.files.length) {
      input.files = e.dataTransfer.files;
      mostra();
    }
  });
  form.querySelectorAll('input[name=tipo]').forEach(function (r) { r.addEventListener('change', mudaTipo); });
  mudaTipo();

  // ---------- envio dos vídeos ----------
  function novoId() {
    var b = crypto.getRandomValues(new Uint8Array(16));
    b[6] = (b[6] & 15) | 64;
    b[8] = (b[8] & 63) | 128;
    var h = Array.prototype.map.call(b, function (x) { return ('0' + x.toString(16)).slice(-2); }).join('');
    return h.replace(/^(.{8})(.{4})(.{4})(.{4})(.{12})$/, '$1-$2-$3-$4-$5');
  }

  function enviaBocado(f, id, inicio, texto) {
    var fd = new FormData();
    fd.append('envio', id);
    fd.append('inicio', inicio);
    fd.append('tamanho', f.size);
    fd.append('descricao', texto);
    fd.append('bocado', f.slice(inicio, inicio + B.bocado), 'bocado');
    return fetch(B.enviar, { method: 'POST', body: fd, headers: { 'X-CSRF-TOKEN': B.csrf, 'Accept': 'application/json' } })
      .then(function (r) {
        return r.json().catch(function () { return {}; }).then(function (d) {
          if (r.ok && typeof d.recebido === 'number') return d.recebido;
          var e = new Error(r.status === 419 || r.status === 401 || (r.ok && r.redirected)
            ? 'A sessão terminou. Atualize a página e entre outra vez.' : (d.message || 'O servidor respondeu com o erro ' + r.status + '.'));
          e.definitivo = r.ok || (r.status >= 400 && r.status < 500 && r.status !== 429) || r.status === 507;
          throw e;
        });
      });
  }

  // Envia um vídeo do princípio ao fim. Se a rede falhar, tenta o mesmo bocado outra vez (até 5 vezes).
  function enviaVideo(f, texto, avanca) {
    var id = novoId(), falhas = 0;
    function segue(inicio) {
      return enviaBocado(f, id, inicio, texto).then(function (recebido) {
        falhas = recebido > inicio ? 0 : falhas + 1;
        if (falhas > 5) throw new Error('O envio parou. Tente outra vez.');
        avanca(recebido);
        return recebido >= f.size ? null : segue(recebido);
      }, function (e) {
        if (e.definitivo || ++falhas > 5) throw e.definitivo ? e : new Error('A ligação falhou. Tente outra vez.');
        return new Promise(function (ok) { setTimeout(ok, 1500 * falhas); }).then(function () { return segue(inicio); });
      });
    }
    return segue(0);
  }

  function enviaTodos(ficheiros) {
    var texto = descricao.value.trim(), barra = progresso.querySelector('progress'), legenda = $('bib-progresso-texto');
    var total = ficheiros.reduce(function (s, f) { return s + f.size; }, 0), feito = 0, falhados = [];
    aEnviar = true;
    botao.disabled = true;
    botao.textContent = 'A enviar…';
    input.disabled = true;
    progresso.hidden = false;
    barra.value = 0;
    ficheiros.reduce(function (antes, f, i) {
      return antes.then(function () {
        function mostraProgresso(bytes) {
          var pct = Math.min(100, Math.floor((feito + bytes) / total * 100));
          barra.value = pct;
          legenda.textContent = (ficheiros.length > 1 ? 'Vídeo ' + (i + 1) + ' de ' + ficheiros.length + ' · ' : '') + pct + '% · não feche esta página';
        }
        mostraProgresso(0);
        return enviaVideo(f, texto, mostraProgresso)
          .catch(function (e) { falhados.push({ ficheiro: f, motivo: e.message }); })
          .then(function () { feito += f.size; });
      });
    }, Promise.resolve()).then(function () {
      aEnviar = false;
      if (!falhados.length) { location.href = B.pagina; return; }
      // Ficam escolhidos só os que falharam, para tentar de novo sem repetir os outros.
      var dt = new DataTransfer();
      falhados.forEach(function (x) { dt.items.add(x.ficheiro); });
      input.disabled = false;
      input.files = dt.files;
      mostra();
      progresso.hidden = true;
      botao.disabled = false;
      botao.textContent = 'Tentar outra vez';
      var bons = ficheiros.length - falhados.length;
      mostraErro((bons ? (bons === 1 ? '1 vídeo foi guardado. ' : bons + ' vídeos foram guardados. ') : '')
        + falhados.map(function (x) { return x.ficheiro.name + ': ' + x.motivo; }).join(' '));
    });
  }

  form.addEventListener('submit', function (e) {
    if (aEnviar) { e.preventDefault(); return; }
    var ficheiros = Array.prototype.slice.call(input.files || []), videos = ficheiros.filter(eVideo);
    if (tipo() !== 'video' && !videos.length) { // imagens: o envio normal do formulário
      botao.disabled = true;
      botao.textContent = 'A enviar…';
      return;
    }
    e.preventDefault();
    var grande = videos.filter(function (f) { return f.size > B.maxBytes; })[0];
    if (!videos.length || videos.length !== ficheiros.length) return mostraErro('Envie as imagens e os vídeos em separado.');
    if (videos.length > MAX) return mostraErro('Envie no máximo ' + MAX + ' vídeos de cada vez.');
    if (grande) return mostraErro(grande.name + ' tem mais de ' + B.maxMb + ' MB. Corte-o no telemóvel ou envie-o em partes.');
    mostraErro('');
    enviaTodos(videos);
  });
  window.addEventListener('beforeunload', function (e) { if (aEnviar) { e.preventDefault(); e.returnValue = ''; } });

  // ---------- ver um vídeo ----------
  var dlg = $('bib-video'), video = dlg.querySelector('video');
  document.querySelectorAll('[data-video]').forEach(function (b) {
    b.addEventListener('click', function () {
      dlg.querySelector('b').textContent = b.dataset.titulo;
      video.src = b.dataset.video;
      dlg.showModal();
      video.play().catch(function () {});
    });
  });
  dlg.querySelector('button').addEventListener('click', function () { dlg.close(); });
  dlg.addEventListener('click', function (e) { if (e.target === dlg) dlg.close(); });
  dlg.addEventListener('close', function () { video.pause(); video.removeAttribute('src'); video.load(); });

  // ---------- vídeos a preparar: a página atualiza-se quando um fica pronto ----------
  if (B.aPreparar) {
    var porMostrar = false;
    setInterval(function () {
      if (document.hidden) return;
      // Nunca a meio de um envio, de uma escolha, de uma edição ou de um vídeo aberto.
      var ocupado = aEnviar || dlg.open || (input.files && input.files.length) || descricao.value.trim() || document.querySelector('.bib-editar[open]');
      if (porMostrar) { if (!ocupado) location.reload(); return; }
      fetch(B.estado, { headers: { 'Accept': 'application/json' } }).then(function (r) { return r.ok ? r.json() : null; }).then(function (d) {
        if (d && d.a_preparar < B.aPreparar) { porMostrar = true; if (!ocupado) location.reload(); }
      }).catch(function () {});
    }, 5000);
  }
})();
