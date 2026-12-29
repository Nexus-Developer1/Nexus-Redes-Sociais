// Envio de ficheiros grandes aos bocados: os vídeos (na Biblioteca e no editor dos posts em vídeo) e as músicas (musica.js).
// enviarVideo({ url, csrf, bocado }, ficheiro, descricao, avanca) → Promise com o id do vídeo; avanca(bytes) a cada bocado.
// enviarAosBocados({ url, csrf, bocado }, ficheiro, campos, avanca) → Promise com a resposta do servidor ao último bocado.
(function () {
  'use strict';
  function novoId() {
    var b = crypto.getRandomValues(new Uint8Array(16));
    b[6] = (b[6] & 15) | 64;
    b[8] = (b[8] & 63) | 128;
    var h = Array.prototype.map.call(b, function (x) { return ('0' + x.toString(16)).slice(-2); }).join('');
    return h.replace(/^(.{8})(.{4})(.{4})(.{4})(.{12})$/, '$1-$2-$3-$4-$5');
  }

  function enviaBocado(cfg, f, id, inicio, campos) {
    var fd = new FormData();
    fd.append('envio', id);
    fd.append('inicio', inicio);
    fd.append('tamanho', f.size);
    Object.keys(campos).forEach(function (k) { fd.append(k, campos[k]); });
    fd.append('bocado', f.slice(inicio, inicio + cfg.bocado), 'bocado');
    return fetch(cfg.url, { method: 'POST', body: fd, headers: { 'X-CSRF-TOKEN': cfg.csrf, 'Accept': 'application/json' } })
      .then(function (r) {
        return r.json().catch(function () { return {}; }).then(function (d) {
          if (r.ok && typeof d.recebido === 'number') return d;
          var e = new Error(r.status === 419 || r.status === 401 || (r.ok && r.redirected)
            ? 'A sessão terminou. Atualize a página e entre outra vez.' : (d.message || 'O servidor respondeu com o erro ' + r.status + '.'));
          e.definitivo = r.ok || (r.status >= 400 && r.status < 500 && r.status !== 429) || r.status === 507;
          throw e;
        });
      });
  }

  // Do princípio ao fim. Se a rede falhar, tenta o mesmo bocado outra vez (até 5 vezes).
  window.enviarAosBocados = function (cfg, f, campos, avanca) {
    var id = novoId(), falhas = 0;
    function segue(inicio) {
      return enviaBocado(cfg, f, id, inicio, campos).then(function (d) {
        falhas = d.recebido > inicio ? 0 : falhas + 1;
        if (falhas > 5) throw new Error('O envio parou. Tente outra vez.');
        avanca(d.recebido);
        return d.recebido >= f.size ? d : segue(d.recebido);
      }, function (e) {
        if (e.definitivo || ++falhas > 5) throw e.definitivo ? e : new Error('A ligação falhou. Tente outra vez.');
        return new Promise(function (ok) { setTimeout(ok, 1500 * falhas); }).then(function () { return segue(inicio); });
      });
    }
    return segue(0);
  };
  window.enviarVideo = function (cfg, f, texto, avanca) {
    return window.enviarAosBocados(cfg, f, { descricao: texto }, avanca).then(function (d) { return d.id; });
  };
})();
