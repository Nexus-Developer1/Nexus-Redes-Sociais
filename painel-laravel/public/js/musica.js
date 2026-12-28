// "Carregar do computador" na música (editor dos vídeos e opções do Reel): envia o ficheiro e escolhe-o na lista.
(function () {
  'use strict';
  document.querySelectorAll('[data-musica-para]').forEach(function (caixa) {
    var lista = document.querySelector(caixa.dataset.musicaPara), botao = caixa.querySelector('button');
    var ficheiro = caixa.querySelector('input[type=file]'), estado = caixa.querySelector('[role=status]');
    function diz(texto, erro) { estado.textContent = texto; estado.classList.toggle('erro', !!erro); }

    botao.addEventListener('click', function () { ficheiro.click(); });
    // escolher o ficheiro ainda não é uma alteração ao post
    ficheiro.addEventListener('input', function (e) { e.stopPropagation(); });
    ficheiro.addEventListener('change', function (e) {
      e.stopPropagation();
      var f = ficheiro.files[0];
      ficheiro.value = '';
      if (!f) return;
      if (f.size > 20 * 1024 * 1024) return diz('A música pode ter no máximo 20 MB.', true);
      var fd = new FormData();
      fd.append('nome', (f.name.replace(/\.[^.]+$/, '').replace(/[_\-]+/g, ' ').replace(/\s+/g, ' ').trim() || 'Música').slice(0, 120));
      fd.append('ficheiro', f);
      botao.disabled = true;
      diz('A carregar “' + f.name + '”…');
      fetch(caixa.dataset.url, { method: 'POST', body: fd, headers: { 'X-CSRF-TOKEN': caixa.dataset.csrf, 'Accept': 'application/json' } })
        .then(function (r) {
          return r.json().catch(function () { return {}; }).then(function (j) {
            if (r.ok && j.id) return j;
            throw new Error(r.status === 419 || r.status === 401 ? 'A sessão terminou. Atualize a página e entre outra vez.'
              : j.errors ? j.errors[Object.keys(j.errors)[0]][0] : 'Não foi possível carregar a música (erro ' + r.status + ').');
          });
        }, function () { throw new Error('A ligação falhou. Tente outra vez.'); })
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
})();
