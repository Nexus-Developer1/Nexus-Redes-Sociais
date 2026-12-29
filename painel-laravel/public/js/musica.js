// Carregar músicas do computador, aos bocados (enviar-video.js): nos editores (vídeos e opções do Reel) fica logo escolhida na
// lista; na página das músicas é o formulário. A caixa leva data-url, data-csrf, data-bocado e data-max (bytes).
(function () {
  'use strict';
  function envia(caixa, f, campos, diz) {
    if (f.size > Number(caixa.dataset.max)) return Promise.reject(new Error('A música pode ter no máximo ' + caixa.dataset.max / 1024 / 1024 + ' MB.'));
    var avanca = function (bytes) { diz('A carregar “' + f.name + '”… ' + Math.min(100, Math.floor(bytes / (f.size || 1) * 100)) + '%'); };
    avanca(0);
    return window.enviarAosBocados({ url: caixa.dataset.url, csrf: caixa.dataset.csrf, bocado: Number(caixa.dataset.bocado) }, f, campos, avanca);
  }
  function escreve(estado) {
    return function (texto, erro) { estado.textContent = texto; estado.classList.toggle('erro', !!erro); };
  }

  document.querySelectorAll('[data-musica-para]').forEach(function (caixa) {
    var lista = document.querySelector(caixa.dataset.musicaPara), botao = caixa.querySelector('button');
    var ficheiro = caixa.querySelector('input[type=file]'), diz = escreve(caixa.querySelector('[role=status]'));

    botao.addEventListener('click', function () { ficheiro.click(); });
    // escolher o ficheiro ainda não é uma alteração ao post
    ficheiro.addEventListener('input', function (e) { e.stopPropagation(); });
    ficheiro.addEventListener('change', function (e) {
      e.stopPropagation();
      var f = ficheiro.files[0];
      ficheiro.value = '';
      if (!f) return;
      botao.disabled = true;
      envia(caixa, f, { nome: (f.name.replace(/\.[^.]+$/, '').replace(/[_\-]+/g, ' ').replace(/\s+/g, ' ').trim() || 'Música').slice(0, 120) }, diz)
        .then(function (m) {
          var o = new Option(m.nome, m.id, true, true);
          o.dataset.url = m.url;
          if (m.ritmo) o.dataset.ritmo = JSON.stringify(m.ritmo);
          lista.add(o);
          lista.dispatchEvent(new Event('input', { bubbles: true }));
          lista.dispatchEvent(new Event('change', { bubbles: true }));
          diz('“' + m.nome + '” carregada e escolhida.');
        })
        .catch(function (e) { diz(e.message, true); })
        .then(function () { botao.disabled = false; });
    });
  });

  var form = document.querySelector('form[data-musica-form]');
  if (form) form.addEventListener('submit', function (e) {
    e.preventDefault();
    var botao = form.querySelector('[type=submit]'), diz = escreve(form.querySelector('[role=status]'));
    botao.disabled = true;
    envia(form, form.elements.ficheiro.files[0], { nome: form.elements.nome.value, origem: form.elements.origem.value, avisar: 1 }, diz)
      .then(function () { location.reload(); })
      .catch(function (e) { diz(e.message, true); botao.disabled = false; });
  });
})();
