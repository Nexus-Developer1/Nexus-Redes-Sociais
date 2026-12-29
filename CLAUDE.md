# Contexto do projeto: NEXUS – Redes Sociais com IA

Responder sempre em **português de Portugal**, de forma simples e direta.
O utilizador preocupa-se com o consumo dos limites do plano: evitar pesquisas web e trabalho desnecessários.

## Objetivo
Sistema que cria posts para as redes sociais da NEXUS de forma autónoma.
**Nenhum post é publicado sem aprovação de uma pessoa.**
- Redes: Instagram + Facebook primeiro (API da Meta). LinkedIn depois, mas é importante (clientes B2B).
- O Instagram tem cerca de 200 seguidores e a empresa quer crescer.

## A empresa
- **NEXUS Solutions / NEXUS IT Solutions**: empresa portuguesa de TI, fundada em 2010. Site: https://nexus-solutions.pt (nxs.pt redireciona para lá).
- Produtos e serviços: PCs, mini-PCs, POS, workstations (3D, CAD, render), servidores e storage, NVIDIA/GPU, Supermicro,
  alta disponibilidade, backup e disaster recovery, cibersegurança, videoconferência, datacenters, redes, UPS Riello,
  bastidores, consultoria e suporte, programa de revendedores.
- Redes: instagram.com/nexus.solutions, facebook.com/nexusolutions, linkedin.com/company/nexussolutions, YouTube.
- Contacto público: info@nexus-solutions.pt, 229 437 980.

## Marca e estilo dos posts
- Cor dominante: **verde** (no site aparecem #61a229, #00b147). Os posts atuais usam verde néon sobre fundos escuros.
- Logótipo: wordmark "NEXUS" (+ "IT SOLUTIONS"). Só temos a versão do site, de 150x28 px (`marca/logo-nexus.png`); **falta a versão em alta resolução**.
- Estilo de referência dos posts atuais: fundo de datacenter futurista verde (gerado por IA), fotos oficiais de produtos,
  títulos em caixas verde-escuras, letra técnica (usámos Rajdhani), logótipo do parceiro (ex.: Supermicro).
- Formato preferido: 1080x1350 (4:5) para o feed; 1080x1080 também serve.

## Como os posts são feitos (decidido)
- O Claude não gera imagens. Fundos realistas vêm de uma **IA de imagens externa**; o Claude escreve o texto e monta o post em HTML/CSS/SVG.
- O HTML é convertido em PNG com um browser sem janela: no painel, `PostRenderer` (servidor); no terminal, `scripts/gerar-post.ps1` (Edge).
- Texto, logótipos e fotos de produtos **nunca** são gerados por IA: o texto é posto em código; logótipos e fotos de produtos vêm de ficheiros oficiais.
- Para testes usámos o Pollinations (gratuito, sem chave): https://image.pollinations.ai/prompt/<texto>?width=1080&height=1350&nologo=true
  Limitações: 1 imagem a cada 45 s, baixa resolução (~686x858), marca de água no canto inferior direito, ignora detalhes do pedido.
  Para produção: API paga (OpenAI ou Google), poucos cêntimos por imagem.

## Ficheiros
- **Modelos fixos** (dica, produto, aviso, evento) em HTML/CSS/JS, formatos 4:5, 1:1 e 9:16: código em `painel-laravel/public/modelos/`, guia em `modelos/LEIA-ME.md`.
  **Padrão do feed (24 nov):** os posts continuam o que já está no Instagram/Facebook da NEXUS — logótipo branco ao centro em
  cima, foto a ocupar o post (pouco escurecida), título em caixas #004D31 em baixo à esquerda, texto de apoio em maiúsculas,
  sem etiqueta nem barra de rodapé; produto e montra com o cabeçalho verde "We make IT for you" (`modelos/email/cabecalho.png`);
  carrossel com "›››". O estilo antigo (fundo escuro, barras verdes, rodapé com o site) já não se usa.
  Os posts da IA são sempre 4:5 (o prompt já não oferece 1:1; `Ia\PostWriter::normalizar` força-o). A pré-visualização do Instagram
  mostra os 1:1 antigos inteiros (`.ig-galeria--quadrado`). Datas: a IA recebe um calendário dos próximos 45 dias com os feriados
  (`AvisoDatas::calendarioParaIa`) e, depois do revisor, `AvisoDatas::acertarDiasDaSemana` corrige o dia da semana de cada
  "<dia>, D de <mês>" (e o "no próximo"/"na próxima"): a IA escrevia "Sábado, 30 de novembro" num ano em que é segunda.
  Cada post novo = pasta com `dados.json` → `.\scripts\gerar-post.ps1 -Pasta <pasta>` cria `post.html` + `post.png`
  e avisa (código 2) se o texto não couber ou faltar uma imagem. Usar sempre os modelos para posts novos.
  **Editor no painel** (para a equipa): "+ Criar post" e "Editar" → `PostEditorController` (imagens e "Outra foto" em `PostImagensController`, email aos parceiros em `PostParceirosController`); a imagem é gerada no servidor pelo
  `App\Services\PostRenderer` (chrome-headless-shell em `/opt/chrome-headless-shell`; no Windows usa o Edge). Dados do modelo em `posts.design`,
  imagens em `public/imagens-posts/design/<id>/`.
- O protótipo inicial do painel (pasta `painel/`) foi apagado a 24 nov; continua no histórico do git e em
  https://claude.ai/artifact/V5St7mNn398ZmY99MaAYgc
- `painel-laravel/`: **painel de aprovação a sério**, em Laravel 13 + SQLite (PHP 8.3 e Composer em `C:\Users\dev01\tools\php83`).
  Sem Vite/npm. **Aspeto = ADN Nexus** (desde 23 nov 2026): `public/css/suite.css` é o sistema de desenho partilhado com o portal,
  a Nexus Infra e a Knowledgebase (verde #16A34A, Poppins, barra lateral escura `painel/lateral.blade.php`). **Não se edita aqui**:
  tem de ficar igual nas apps (copiar de `Desktop/portal/public/css/suite.css`). O que é só deste painel fica em `public/css/painel.css`.
  O `suite.css` usa `.caixa`, `.legenda`, `.filtros`, `.procura`, `.lateral`, `.principal` e `.topo` com outro sentido: no painel usar
  `.bloco`, `.legenda-post`, `.filtros-bib`, `.procura-img`. Páginas sem barra lateral: `@section('sem_lateral', '1')`.
  "Criar post" (16 dez): os tipos em cartões com a miniatura do exemplo (`public/img/tipos/<modelo>.jpg`, 320 px, feitas com o `PostRenderer` no servidor; refazer se os modelos mudarem), em grupos Conteúdo / Produtos / Avisos e eventos / Pessoas e clientes; o formato com um desenho. Usa a largura toda e cabe no ecrã sem scroll: com 1500 px ou mais os grupos ficam lado a lado (uma coluna igual por tipo, `--total`; miniatura em cima; `subgrid`) e o formato ao lado do nome do post. **17 dez ("utiliza toda largura e profundidade da página"):** sem limite de largura; com 1700 px de largura e 760 de altura a página ocupa a altura da janela e os tipos ficam em duas linhas (Conteúdo + Produtos; Avisos + Pessoas, `--meio`) de cartões que crescem com a janela (miniatura ao lado do texto, tamanho com `cqw`/`cqh`; com 1100 px de altura, miniatura em cima). O visto está dentro da miniatura. "Voltar" no canto superior direito (`.criar-topo`): volta à página de onde se veio (ex.: calendário) ou, sem isso, aos posts.
  **Tipos novos (17 dez):** "Caso de cliente" (`caso`: etiqueta "Caso de sucesso", `cliente`, título e resultados em cartões com os `pontos`), "Testemunho" (`testemunho`: a citação no `titulo`, numa caixa com aspas, e `autor` + `cargo`) e "Equipa e bastidores" (`equipa`: foto da equipa, etiqueta "Equipa NEXUS", título, texto e `nafoto`). São sobre pessoas e clientes reais: **a IA nunca os escolhe** (não pode inventar clientes, citações nem fotos) e, ao refazer um, mantém o tipo e os nomes (`PostRenderer::MODELOS_MANUAIS`, `CAMPOS_PESSOAS`, `Ia\PostWriter::rever`). O modelos.js avisa se ficar o texto de exemplo ("Nome do cliente", "Nome Apelido", "quem aparece"). Renders de teste no servidor: usar um id numérico livre (ex.: 999999) para a pasta, porque o browser só lê fotos em pastas de posts com número.
  Organização (23 nov): cada página = `<div class="pagina">` + `<x-cabecalho titulo= sub=>botões</x-cabecalho>` (componente em
  `resources/views/components/cabecalho.blade.php`). Na fila não há coluna à direita: "Pedir um post à IA" é uma janela (`#dlg-pedir`).
  Calendário (16 dez, reorganizado a pedido): uma só barra (mês à esquerda; legenda e total à direita); em ecrãs de 1024 px ou mais a página ocupa a altura da janela, sem scroll, e todos os dias têm o mesmo tamanho (posts numa linha; um script deixa à vista os que cabem, sempre pelo menos um; sem script, 3; "+N outros" abre uma janela com todos os posts do dia, hora, título e estado, e "+ Criar post neste dia", `dialog.dialogo-dia`; cada post em `painel/calendario-post.blade.php`), o feriado ao lado do número do dia, dias passados esbatidos.
  "Para aprovar" tem o seletor "Ordenar" como na Nexus Infra (15 dez): Publicado/Criado: Mais recente/Mais antigo (`?ordem=publicado-recente|publicado-antigo|criado-recente|criado-antigo`, `PainelController::ORDENS`); por defeito "Criado: Mais recente" (o último post feito em cima; `ORDEM_DEFEITO`).
  Cartão do post: só imagem, título, data · redes, legenda e botões; o secundário (Instagram, Stories, imagem grande, outra foto,
  origem, histórico) está no menu "⋯" (`details.mais-opcoes`). Clicar na imagem abre a pré-visualização do Instagram
  (`painel/instagram.blade.php`). O estado só aparece quando diz algo (Atrasado, Em criação, Alteração pedida).
  **17 dez ("organiza melhor a informação"):** imagem de 190 px; uma linha "quando" (data, que fica laranja se atrasado, e o estado: "Atrasado: a data já passou", com a explicação ao passar o rato) e outra "onde" (redes e Parceiros em etiquetas, `.rede-chip`); a legenda corta em 3 linhas inteiras (`line-clamp`); a caixa amarela do atraso saiu (fica a confirmação do "Aprovar"); os botões ficam sempre no fundo do cartão.
  Editor: uma coluna de campos por passos (1 Texto da imagem · 2 Fundo · 3 Legenda · 4 Publicação) dentro de `#design`
  (o editor.js só lê `[data-campo]` dentro de `#design`); ícone, botão e tema (`rodape`, para a capa do email) em "Mais opções da imagem"; o campo "etiqueta" saiu a 25 nov (já não aparecia na imagem); na legenda,
  "Escrever com IA" à vista e o resto em "Melhorar com IA". Aviso: sai na véspera, por isso a "Data" da imagem = dia seguinte
  à publicação e o texto "Voltamos na …" = próximo dia útil (`App\Support\AvisoDatas`; o editor.js repete o cálculo quando se
  muda o dia e só troca campos vazios, o exemplo ou o último valor automático). "Eliminar post" (`posts.destroy`, `painel/eliminar.blade.php`) está
  no "⋯" do editor e do cartão: só para idea/creating/pending/revising/rejected (`Post::ELIMINAVEIS`), nunca se já saiu numa rede
  nem com a IA a trabalhar nele (`motivoParaNaoEliminar`); apaga as imagens e o histórico e fica uma linha no laravel.log. Login obrigatório; cada decisão fica no histórico (`post_reviews`) com quem e quando.
  Arrancar: `cd painel-laravel; php artisan serve` → http://localhost:8000. Testes: `php artisan test`.
  Estados do post: idea, creating, pending, revising, approved, rejected, published.
  Comandos (correm sozinhos no servidor; os antigos post:pendentes, post:submeter e post:ideia, do tempo em que o Claude fazia
  os posts à mão, foram apagados a 24 nov — hoje tudo entra pelo painel e pela IA automática):
  - `php artisan post:publicar [--simular]`: publica na Meta os posts aprovados cuja hora chegou (cron a cada 5 min no servidor). Sem `META_PAGE_TOKEN` no `.env` não publica nada.
    Um só processo de cada vez (cache lock). Nada sai mais de 6 h depois da hora marcada (`PublicarPosts::MAX_ATRASO_HORAS`): fica uma nota para mudar a data.
    Depois de 3 falhas, o cartão tem "Tentar publicar de novo".
  - `php artisan post:reagendar` (cron a cada 5 min, 17 dez a pedido): os posts **por aprovar cuja hora passou** passam para o próximo dia útil livre, à mesma hora (`App\Support\DiaLivre`: segunda a sexta, sem feriado e sem outro post nesse dia; os avisos não ocupam o dia), com uma linha no histórico (`auto_rescheduled`). Continuam por aprovar. Avisos e eventos não mudam (a data está no texto). Os pedidos à IA sem data também vão para o dia da IA só se estiver livre, senão para o próximo dia livre (`TratarPedidos::criar`; antes, os posts das notícias ficavam todos no mesmo dia e hora).
  - `php artisan post:lembrar`: de hora a hora (8h–20h) envia um lembrete por email dos posts ainda por aprovar a menos de 48 h da data (um por versão, `posts.lembrete_em`).
  - `php artisan ia:noticias [--pedido]` — **página "Notícias de IA"** (desde 24 nov): o agente lê os feeds RSS/Atom de
    `config/ia.php` `fontes_noticias` (10 fontes: OpenAI, Anthropic (pelo Google Notícias, só anthropic.com), Google AI, NVIDIA, Hugging Face, Microsoft, AWS ML, TechCrunch, The Verge,
    MIT Tech Review; só texto, últimos 10 dias, 15 por fonte, guarda em `noticias_ia` sem repetir o link) e a IA faz o resumo
    (`Ia\ResumoNoticias::resumir`, JSON: título, introdução, 4–7 destaques com os ids das notícias, "para a NEXUS", ideias de posts;
    guardado em `resumos_ia`). Segunda e quinta às 08:00; "Recolher agora" põe um pedido em cache que o `--pedido` (a cada minuto)
    atende. O texto dos feeds vai à IA como DADOS (nunca instruções) e só se mostra escapado; a IA só pode citar ids da lista.
    Em cada destaque e ideia há "Pedir um post sobre isto" (um pedido à IA, como o "Pedir um post à IA").
    **Geral (15 dez):** é o que abre em "Notícias" (sem `?ver=`; `?ver=todas`; links antigos `?ver=geral` também): **só a lista de todas as notícias** das três vertentes, cada uma com a etiqueta da vertente e à direita a caixa "Vertentes" (Geral, IA, Parceiros, Ciber). Essa caixa (`painel/noticias-vertentes.blade.php`) está em todas as páginas das Notícias: Geral, e Resumo, Notícias e Resumos anteriores de cada vertente, com a aberta marcada; mudar de vertente mantém o separador (do Geral vai-se às Notícias). Nas Notícias de uma vertente, as fontes/marcas aparecem numa caixa igual por baixo. Ligações (16 dez): a etiqueta da vertente de cada notícia do Geral leva às notícias dela; o nível de uma notícia ("Perigo crítico"…) leva ao resumo; o último resumo tem "Ver as notícias do resumo" (`?destaque=1`). Sem separadores. A barra de botões de cima (Geral, IA, Parceiros, Ciber; `.vertentes`) saiu de todas as páginas a pedido (16 dez): escolhe-se a vertente, e volta-se ao Geral, na caixa "Vertentes", à direita das notícias nem resumo (o "Resumo geral" com "O mais importante agora" foi feito e retirado a pedido no mesmo dia). O resumo da IA é `?ver=resumo` (o `?resumo=<id>` sem `ver` continua a abrir um resumo de IA).
    **Vertentes** (página "Notícias" no menu): "Inteligência Artificial" (Resumo, Notícias, Resumos anteriores),
    "Parceiros tecnológicos" (`?ver=parceiros`, 24 nov) e "Cibersegurança" (`?ver=ciber`, 14 dez), numa barra de botões no topo (`.vertentes`). Resumo (14 dez, refeito a pedido): duas colunas (`.resumo-grelha`) — à esquerda o panorama (`.resumo-cabeca`) e os destaques numa lista, um por linha, com o texto inteiro, a cor do nível e "Pedir um post" à direita (`.destaques`); à direita "Para a NEXUS" e as ideias de posts (`.resumo-lado`, fica fixa ao descer); as listas das três vertentes também em duas colunas: as notícias por dia, uma por linha (título, nível se entrou no último resumo, fonte e hora, descrição), e à direita a procura, "Em destaque no resumo" (`?destaque=1`) e as fontes/marcas numa lista. Resumos anteriores: por mês, um por linha (datas num bloco, título, primeiros destaques, contagem dos níveis; `.anteriores`).
    **Topo das Notícias (16 dez, a pedido):** em vez dos separadores, o nome da vertente (ou "Geral · N notícias") e, nas vertentes, o seletor Resumo | Notícias (`.segmento`). Os resumos anteriores escolhem-se na data do resumo (menu `details.resumo-escolher`: os 8 mais recentes e "Ver todos os resumos anteriores", que abre `?ver=…-anteriores`, a página "Todos os resumos"). Cartão do topo do resumo: data ⌄ · contagem · "Ver as notícias do resumo" numa linha (é uma `div`: um `details` dentro de `<p>` parte o HTML), título, introdução e a contagem dos níveis; em cada destaque o nível e o título na mesma linha e "O que fazer" numa caixa verde.
    **Resumo em cada vertente (14 dez):** IA, Cibersegurança e Parceiros têm cada uma os separadores Resumo | Notícias | Resumos
    anteriores (`?ver=` resumo/noticias/anteriores; parceiros-resumo/parceiros/parceiros-anteriores; ciber-resumo/ciber/ciber-anteriores;
    `NoticiasIaController::ABAS`). `resumos_ia.vertente`; `Ia\ResumoNoticias::resumir(..., $vertente)` tem instruções próprias por vertente
    e cada destaque traz `nivel` (critico só na ciber, alto, medio, baixo): os destaques vêm ordenados do mais urgente e o cartão mostra
    "Perigo crítico"/"Prioridade alta" com cor (`ResumoIa::etiquetaNivel`). Na ciber cada destaque tem também "O que fazer" (`acao`).
    O agente faz os três resumos (IA, ciber, parceiros) com 65 s de pausa entre pedidos (`NoticiasIaCommand::PAUSA`) e no máximo 980 tokens cada (`ResumoNoticias::MAX_TOKENS`; sem isto a Groq recusa com 429 por passar ~1000 OTPM);
    parceiros sem resumo anterior vão 10 dias para trás. Os resumos antigos não têm nível (sem etiqueta).
    **Tradução e "Post pedido" (14 dez):** depois de cada recolha a IA traduz os títulos para PT-PT (`Ia\TraducaoNoticias`, 10 por pedido com 25 s de pausa, até 120 por volta; `noticias_ia.titulo_pt`; o original fica ao passar o rato e é o que vai no pedido do post; `php artisan ia:noticias --traduzir` só traduz). **Só os títulos**: na Groq o modelo só escreve ~1000 tokens por minuto (OTPM), partilhados com os posts; as descrições ficam no original. O "Post" de uma notícia guarda `post_requests.noticia_id`: a notícia passa a mostrar "Post pedido"/"Ver o post" e não aceita outro pedido (`PostRequest::ativos()`; se falhar ou o post for eliminado, volta o "Post"). As descrições saem sem "The post … appeared first on …" e "[…]" (`NoticiaIa::limparDescricao`).
    **Parceiros tecnológicos**: as notícias das 13 marcas de `config/ia.php` `fontes_parceiros`
    (AMD, Intel, NVIDIA, Supermicro, Micron, Microsoft, VMware, DataCore, Open-E, Altaro, Riello UPS, Netgear, Ubiquiti), filtro por
    marca e "Post" em cada notícia. Ficam na mesma
    tabela com `noticias_ia.vertente` = 'parceiros' (`NoticiaIa::IA` / `PARCEIROS` / `CIBER`), até 30 dias e 6 por marca (com resumo próprio). Intel, Netgear, Ubiquiti e Micron não têm RSS que funcione: vão pelo Google
    Notícias (títulos sem o " - site", páginas genéricas com menos de 4 palavras ficam de fora). Logótipos oficiais a cores em
    `public/img/marcas/<marca>.svg|png` (Wikimedia Commons e sites das marcas; Riello UPS e Open-E do site oficial; Altaro, DataCore
    e Ubiquiti só o símbolo, por isso a etiqueta mostra também o nome). Os SVG foram verificados: sem scripts.
    **Cibersegurança** (14 dez, terceira vertente, `?ver=ciber`): 9 fontes de `config/ia.php` `fontes_ciber` (CNCS e "Em Portugal"
    pelo Google Notícias, The Hacker News, BleepingComputer, SecurityWeek, Dark Reading, Krebs, Microsoft Security, ESET; a CISA
    recusa pedidos automáticos), últimos 10 dias, 8 por fonte, filtro por fonte e "Post" em cada notícia (pede um post para
    empresas, sem alarmismo nem nomes de vítimas). Cartão partilhado: `painel/noticia-post.blade.php`. **"A IA está a fazer" (15 dez):** na barra lateral, por baixo de "Notícias", os posts que a pessoa pediu à IA e ainda estão a ser feitos (rodinha e barra a carregar; `lateral.blade.php`, `PostRequest::nomeCurto`). Em qualquer página o layout pergunta a `/ia/estado` de 5 em 5 s (os ids ficam no localStorage, para avisar mesmo depois de mudar de página); quando acaba aparece um aviso no canto ("Post pronto para aprovar" + "Ver o post", ou "O pedido falhou") e uma notificação do sistema se a pessoa deixou (pergunta-se ao pedir um post). **Interesse (15 dez):** cada notícia tem "Tenho interesse" / "Não tenho interesse" (`noticias_ia.interesse` true/false/null, `interesse_por`, `interesse_em`; marca da equipa, a última escolha vale; carregar outra vez tira-a; `NoticiasIaController::interesse`). As sem interesse ficam esbatidas; na coluna da direita, "Interesse" filtra (`?interesse=sim|nao`). Na recolha, as notícias novas do **mesmo tema** de uma marcada sem interesse nos últimos 90 dias não entram (`App\Support\TemaParecido`: palavras importantes do título em comum, pelo menos 3 e 60% das do título mais curto; títulos de 4 palavras ou menos só com todas; sem IA), e as sem interesse não vão ao resumo da IA.
    **Só português e inglês (17 dez, a pedido):** o blog da VMware trazia notícias em japonês e o da DataCore em francês e italiano; `NoticiasIa::lerFeed` deixa de fora as que não estão em português nem em inglês (`App\Support\Idioma`: outra escrita, ou palavras pequenas de outra língua latina; sem IA). As já guardadas saíram na migração `2026_12_17_000003`.
    **Fontes acrescentadas no painel (17 dez):** na caixa "Fontes"/"Marcas" de cada vertente, "+ Adicionar" (`#dlg-fonte`, `FontesNoticiasController`): nome e endereço do site ou do feed; o painel encontra o feed RSS/Atom (`NoticiasIa::descobrirFeed`: o próprio endereço, o `<link rel="alternate">` da página ou /feed, /rss…) e recusa se não houver feed ou se as notícias não estiverem em português/inglês. Ficam na tabela `fontes_noticias` (`App\Models\FonteNoticia`) e o agente lê-as depois das de `config/ia.php` (`NoticiasIa::fontes`). O × tira a fonte e as notícias dela (as do config não se tiram no painel). **Segurança:** o servidor está na rede interna, por isso estes endereços passam sempre por `App\Support\EnderecoPublico` (só http/https nas portas 80/443, só IPs da internet, o IP verificado é o usado no pedido e cada redirecionamento é verificado).
  - **Só administradores (17 dez, a pedido):** os papéis Aprovador e Editor (16 dez) saíram: quem tem acesso ao painel é administrador e pode tudo (pedir, criar, editar, aprovar, eliminar, parceiros e utilizadores). Com o portal, o acesso dá-se na Gestão (sem escolher papel; o commit 7c776eb do portal foi desfeito no bf8435c; no servidor o portal atualiza-se com `sudo -u app-portal git -C /var/www/portal pull`). Os links de aprovação dos emails e a lista de quem os recebe confirmam o acesso no portal na hora (`User::temAcessoAgora`): quem perdeu o acesso ou foi desativado deixa logo de poder decidir pelo email, mesmo sem abrir o painel; se o portal não responder, não decide. **A página Utilizadores saiu (17 dez, a pedido)**, com a secção "Gestão" do menu: as contas e os acessos gerem-se só na Gestão do portal (sem portal, criar contas pelo tinker).
  - **Posts a ser refeitos (16 dez):** depois de "Pedir alteração", enquanto a IA faz a imagem nova ("Em criação"), o post continua em "Para aprovar" e conta lá (`Post::scopeEmRefacao`, `PainelController::contagem`); a página espera e atualiza-se sozinha quando acaba.
  - **Menu dos posts (16 dez, a pedido):** "Para aprovar", "Agendados", "Ideias e em criação" e "Histórico" são uma só entrada, **"Posts"** (grupo "Publicar"; o número é o de "Para aprovar"), com o seletor no topo da página (`.segmento-posts`, os números de cada secção); os `?ver=` continuam iguais.
  - **Menu (24 nov):** a página "Pedidos de posts" juntou-se a "Ideias e em criação": no topo dessa secção, os pedidos à IA ainda
    sem post (a fazer agora, com rodinha, ou que falharam, com o erro e "Tentar outra vez"; `painel/pedidos.blade.php`). Os pedidos
    de uma ideia já aparecem no cartão da ideia. `?ver=pedidos` abre "Ideias e em criação". O número do menu conta também esses pedidos. **"Publicados" e "Rejeitados" são agora uma só entrada, "Histórico"** (`?ver=historico&estado=publicados|rejeitados`,
    `PainelController::HISTORICO`), com os separadores "Publicados | Rejeitados" e os números; vai por páginas e não tem número no menu.
    `?ver=publicados` e `?ver=rejeitados` continuam a funcionar.
  - **Interruptor dos emails:** `EMAILS_LIGADOS=false` no .env do servidor = não sai nenhum email (aprovação, lembretes, parceiros,
    testes); os posts continuam a ser feitos (a faixa "Emails desligados por agora" e a "Publicação automática por ligar" saíram do painel a pedido a 15 dez). Nada fica marcado como enviado.
    Desligado a 24 nov a pedido (recomeço do zero); para ligar: EMAILS_LIGADOS=true e `php artisan config:cache`.
  - `php artisan post:enviar-parceiros [--simular]` (cron a cada 5 min): **posts também por email aos parceiros** (desde 24 nov).
    Lista na página "Parceiros" (`parceiros`, organizada como os Utilizadores desde 14 dez: "Adicionar parceiro" e "Juntar uma lista" em janelas, separadores Todos | A receber | Deixaram de receber, procura e ações no "⋯"; adicionar, colar do Excel/CSV, "Parar de enviar" = `ativo` false; importar nunca reativa
    quem saiu). **Regra (24 nov): cada post tem SEMPRE as duas vertentes** — redes sociais (Instagram, Facebook e LinkedIn sempre,
    `Post::REDES_SEMPRE`; a IA não tira nenhuma) e email aos parceiros (`posts.enviar_parceiros`, ligado por defeito). Só como exceção
    se desliga ("Não enviar este aos parceiros" no "⋯" ou no passo 4 do editor), e só antes de aprovar. Quem aprova vê as duas: o email
    de aprovação leva também a capa do email aos parceiros, e no painel "✉ Ver o email" (`posts.partnersPreview`) abre o email tal
    como sai. Os posts aprovados antes desta regra não mudaram (foram aprovados sem o email). Sai à hora marcada do post, só aprovado/publicado,
    até 6 h depois (como `post:publicar`, independente da Meta). Um email por parceiro (`App\Mail\PostParaParceiros`), registado em
    `parceiro_envios` (único por post+parceiro: nunca repete; 3 tentativas; até 120 por volta, 2,1 s entre emails = limite do M365).
    As imagens vão DENTRO do email (JPEG 720 px, `Miniatura::caminho`): os parceiros não chegam ao servidor interno. Legenda sem as
    linhas de hashtags; sair = link mailto para o remetente. Fim do envio: `posts.parceiros_enviado_em` + histórico; depois disso o post
    não se elimina. "Enviar-me um teste" manda o mesmo email só para quem carrega.
    Aspeto = modelo da newsletter da NEXUS no E-goi (versão web de "Esta sexta-feira estaremos encerrados"): cabeçalho verde com
    a diagonal, imagem do post, título #00BA4C, texto #4B4B4B, "WE MAKE IT FOR YOU", produtos (→ configurador), "Torne-se um parceiro"
    (→ /programa-parceiros-nexus/), marcas, contactos, redes e rodapé #C1D59F. Peças em `resources/email-parceiros/` (tiradas da
    versão web; o cabeçalho é o topo de OUT-OF-OFFICE.png recortado). Remetente "NEXUS IT Solutions" (`PARCEIROS_REMETENTE`).
    Capa do email = `PostRenderer::capaEmail()` (1200 de largura; a altura segue a foto, que NUNCA é cortada: só o canto da
    diagonal tapa uma ponta; fotos muito altas/largas aparam só as pontas até ficarem no máximo quadradas, conforme o
    enquadramento — nada de faixas desfocadas, ficavam feias; JPEG `email-<hash>.jpg` na pasta do post, refeita só se o post mudar):
    cabeçalho com a zona abaixo da diagonal transparente (`public/modelos/email/cabecalho.png`), a foto de fundo do post a começar
    na diagonal (y=282; nunca por trás do verde, senão esconde metade da foto; sem foto, verde da marca) e o tema (rodapé do post) em caixas #004D31 como "OUT / OF OFFICE". Se falhar, o email leva o
    cabeçalho e a imagem do post. Nos testes está desligada (`EMAIL_CAPA=false`).
    **Avisos** (`Post::isAviso()`): a capa é sempre a original da newsletter, escritório da NEXUS + "OUT OF OFFICE"
    (`PostRenderer::CAPA_EMAIL_AVISO` = `public/modelos/email/out-of-office.jpg`, 1200×800), a pedido a 24 nov.
    O **post do aviso nas redes** usa a mesma imagem (`modelos.js`, classe `.ooo`): em 4:5 o recorte do logótipo e das caixas
    "OUT / OF OFFICE" a fundir-se no verde, com a data e o "Voltamos na…" por baixo; em 1:1 e Stories a imagem inteira e a data
    por baixo. O título e a foto de fundo do aviso já não aparecem na imagem (o título fica para o painel e o texto alternativo).
  **Regras de segurança (23 nov 2026):** as decisões são atómicas (`Post::decide(..., $de)` só grava se o post ainda estiver nesses estados);
  a IA ao refazer só grava se o post ainda estiver à espera DESSA alteração (fica "Em criação" enquanto gera a imagem) e só muda a data/redes se o pedido falar delas;
  aprovar exige imagem e data; as imagens (e o Reel) gravam-se primeiro e só depois se apagam as antigas (`Post::guardarImagens`, `PostRenderer::limparGeradas`); se o post foi aprovado enquanto a imagem era gerada, fica a imagem aprovada e as novas saem; "Desfazer" é recusado se o post já saiu numa rede; pedidos "a fazer" há mais de 20 min passam a falhados.
  Miniaturas dos cartões e da biblioteca: `App\Support\Miniatura` (JPEG feito na 1.ª vez em `public/imagens-posts/mini/`).
  - `php artisan post:tratar-pedidos` (cron a cada minuto): a **IA automática** cria os posts de "Pedir um post" e refaz os que têm
    "Pedir alteração" (só posts com modelo; o pedido pode trazer a data de publicação, que a IA não muda), gera a imagem com os modelos e põe-nos "À espera de aprovação". Nunca aprova nem publica. Ao refazer, a foto fica, **a não ser que o pedido peça outra** (17 dez: "mete uma imagem alusiva ao Natal" não mudava nada): `PostWriter::pedeFoto` ("outra foto", "muda a imagem", "imagem alusiva…"; não "o texto da imagem") → a IA dá a pesquisa em inglês a partir do pedido e escolhe a foto com o pedido a mandar (`FotosIa::escolher(..., $pedido)`), sem repetir a que tinha; se nenhuma servir, fica a antiga. Num aviso, a foto pedida substitui a imagem "OUT OF OFFICE" (`design.imagem_aviso` = `foto`: o aviso fica como os outros posts, com foto, logótipo e título; capa do email com a foto); no editor, passo "Fundo", "Imagem do aviso" escolhe entre as duas. **Imagens no "Pedir alteração" (17 dez):** pode colar-se um print (Ctrl+V), arrastar ou "Anexar imagem" (até 4, 10 MB cada; vão à IA juntas numa só imagem, `AnexosPedido::juntas`, porque a Groq conta ~2000 tokens por imagem, seja qual for o tamanho, e só aceita 7000 por minuto; `form[data-anexos]`, script no `layout.blade.php`). Guardam-se refeitas em JPEG (máx. 1600 px, nome aleatório `pedido-….jpg` na pasta do post; `App\Support\AnexosPedido`) e os nomes ficam em `post_reviews.imagens`; aparecem no cartão ("Alteração pedida") e no histórico. Ao refazer, a IA vê-as (o modelo da Groq aceita imagens; vão a 768 px) e, se o pedido for para usar uma como foto de fundo, devolve `foto_anexo` e essa imagem passa a ser a foto (`Post::anexosDoPedido`) — **só se o texto do pedido o disser** (`PostWriter::pedeUsarAnexo`: "usa esta foto", "como fundo"…): um print é para mostrar o problema (17 dez: "as letras estão muito grandes" + print punha o print no post). "Volta à imagem anterior" repõe `design.foto_anterior` (guardada a cada troca; `pedeFotoAnterior`). Pedir outra foto muda-a sempre (se a IA não aprovar nenhuma, fica a mais relevante da pesquisa). **Tamanho da letra:** `design.tamanho_letra` = pequena|grande (editor, "Mais opções da imagem", ou a IA quando se pede letras maiores/menores; `modelos.js` multiplica o título por 0,8/1,15); o aviso com foto tem o título a 72% do aviso habitual.
    Fornecedor com API formato OpenAI em `config/ia.php` (`IA_ENDERECO`, `IA_CHAVE`, `IA_MODELO`=qwen/qwen3.8-27b, o melhor em PT-PT); **IA de produção: Groq**,
    conta própria da NEXUS (não usar a chave da conta partilhada da advocacia). Sem `IA_CHAVE` não faz nada.
  - `php artisan post:calendario-ia` (cron a cada minuto): **calendário automático**. A IA troca o tema das ideias com "Trocar tema",
    faz cada ideia sozinha `IA_IDEIAS_DIAS_ANTES` (7) dias antes da data e, de segunda a sexta, propõe uma vez por semana as ideias da semana
    seguinte até `IA_IDEIAS_POR_SEMANA` (3 por defeito; **1 no servidor desde 23 nov 2026**), a pensar nos feriados e dias especiais (`App\Services\DatasEspeciais`).
    Os **avisos não contam** (`Post::isAviso()`: modelo "aviso", "Tipo: aviso" ou título começado por "Aviso"); num feriado em dia útil sem aviso,
    a IA pode propor o aviso além do post da semana. Botão "✨ Propor ideias" no calendário
    (ou `--propor`). 0 em qualquer das duas desliga essa parte.
    **Avisos repetidos (25 nov):** cada aviso fala do primeiro feriado nos 10 dias a seguir à publicação (`Post::feriadoDoAviso`);
    um feriado que já tem aviso (mesmo a sair na semana anterior, como numa ponte) não pede outro (`Post::avisosDoFeriado`), e o
    cartão de um aviso com outro para o mesmo fecho mostra "Pode ser repetido" (`Post::avisosRepetidos`; sem feriado = mesmo dia). Ideias cujo pedido falhou não se repetem sozinhas (fica o botão).
  - **Carrossel**: `design.carrossel` + `design.slides` (até 8: destaque, título, texto) + `design.fecho`. Capa = o modelo normal com "Deslize ›",
    depois um slide por ponto e no fim os contactos (automático). O `PostRenderer` gera uma imagem por slide (3 browsers de cada vez);
    a capa fica em `image_path` e todas em `posts.imagens_carrossel`. **A IA nunca decide sozinha**: quem pede escolhe "Imagem única"
    ou "Carrossel" em "Pedir um post" (`post_requests.carrossel`) e em "+ Criar post"; ideias automáticas = imagem única;
    "Pedir alteração" só passa a carrossel se o pedido o disser. No editor é o visto "Carrossel".
    Publicação: carrossel nativo no Instagram e post com várias fotos no Facebook. Só feed (4:5 ou 1:1), não Stories.
  - **Stories**: rede "Stories" (Instagram). Com ela marcada, o `PostRenderer` gera também a capa em 9:16 (`posts.imagem_story`);
    os posts novos da IA e do painel com Instagram levam-na por defeito. Publica com `media_type=STORIES` (`instagram_story_id`).
    No editor: botões "Feed | Stories" na pré-visualização; no cartão, a etiqueta "Stories ↗" abre a versão 9:16.
  - **Reels (16 dez):** rede "Reels" (Instagram), só quando se marca no editor (a IA não a põe; `Post::AUTO_NETWORKS` mantém-na nas alterações).
    Ao gerar a imagem, o `PostRenderer::reel()` faz um vídeo 1080x1920 de 10 s, sem som: tira o post 9:16 em 4 camadas
    (fundo, cabeça, título, resto; `P.camada` em `modelos.js` + regras `.camada-*` em `modelos.css`, PNG transparentes) e o ffmpeg
    junta-as (fundo a aproximar devagar; logótipo, título e resto a aparecer e a subir). ~30 s no servidor. Guarda `posts.video_reel`
    (`reel-*.mp4` na pasta do post). ffmpeg em `/usr/bin/ffmpeg` (instalado pelo `instalar-servidor.sh`; `RENDER_FFMPEG` para outro).
    Publica com `MetaPublisher::publishReel` (REELS, envio resumable, `share_to_feed=false`; `instagram_reel_id`) — **ainda não testado na Meta** (falta o token).
    No editor "▶ Ver o Reel"; no cartão, no "⋯".
  - **Posts em vídeo / montagens (28 dez, tudo grátis, feito no servidor com o ffmpeg):** em "Criar post", o formato "Vídeo" **não tem tipo de post** (os tipos desaparecem, a pedido): cria um post com `design` = null e `posts.montagem` (JSON: `cenas` com `id` da biblioteca, `inicio`, `duracao`, `texto`, `enquadramento`; `abertura`, `fecho`, `musica`, `som`; `Post::eMontagem()`). Editor próprio: `painel/video.blade.php` + `public/js/montagem.js` (escolher vídeos e fotos da biblioteca, ordenar, cortar, frase por cena, abertura, fecho com o logótipo, música, ensaio ao lado); grava em `MontagemController::update`.
    O vídeo é feito em segundo plano por `php artisan post:montagens` (cron a cada minuto, `App\Services\MontagemVideo`): o browser desenha **todos os quadros** com o motor `public/modelos/montagem-motor.js` (o mesmo do ensaio), oito por folha JPEG de 4×2 telas, três folhas ao mesmo tempo com pouca prioridade (3 a 12 quadros por segundo conforme o estilo: um vídeo de 15 s demora 1 a 3 minutos), e o ffmpeg separa-os (`untile`) e põe o som e a música. Os vídeos das cenas vão ao browser já em quadros JPEG. Até 20 cenas e 3 minutos (29 dez, a pedido; eram 90 s): acima de 90 s o editor avisa que o Instagram pode não mostrar o vídeo no separador Reels, e a qualidade máxima baixa para o ficheiro não passar dos 300 MB do Instagram (`MontagemVideo::MAX_SEGUNDOS`, `SEGUNDOS_REELS`, `MAX_MEGABITS`). Medido no servidor: 2:55 no estilo Batida = 17 minutos, 1 GB de disco temporário e um ficheiro de 98 MB. `montagem_estado` a_fazer/pronto/falhou; `montagem_pedido` muda em cada "Guardar" (o vídeo de uma versão antiga deita-se fora). **Só se envia e aprova com o vídeo pronto** (`Post::decide` também o confirma, por causa do email). Mudar só a legenda, a data ou as redes não refaz o vídeo.
    **Estilos (28 dez, "são todos praticamente iguais, baseia-te no CapCut"):** 11 estilos com composições mesmo diferentes, não só cores: Batida (por defeito), Ecrã dividido, Parede de fotos, Néon 3D, Glitch, Letras gigantes, Rolo de filme, Fotos na mesa, Revista, No telemóvel e Cinema. Cada um é uma função do tempo em `ESTILOS` no `montagem-motor.js` (diz o que está no ecrã no segundo T, sem guardar nada de um quadro para o outro); o nome, a descrição, os segundos de cada foto e se o enquadramento conta (`quadro`) estão em `App\Support\LinhaMontagem::ESTILOS`. **Estilo novo = função no motor + linha no PHP + amostra em `public/img/estilos/<chave>.jpg`** (oito momentos lado a lado, 1440×320; o cartão mexe-se ao passar o rato); um teste confirma que as três listas batem certo. No motor evitar `translate3d`, `filter: brightness` em muitas imagens e reflexos: cada um faz o servidor demorar várias vezes mais (usar `luz` para escurecer). Letras livres (OFL) em `modelos/fontes/`: Anton, Playfair Display, Caveat e VT323, além da Rajdhani. "Baralhar efeitos" (`montagem.variacao`, sorteada em cada vídeo novo) muda a ordem das composições e dos movimentos (`vez` no motor). "Cortar ao ritmo da música" (`montagem.ritmo`, ligado por defeito): `App\Services\RitmoMusica` mede a batida e a parte mais forte com o ffmpeg, sem IA (`musicas.ritmo`, medido uma vez), as cenas duram um número certo de batidas e a música começa de forma a que a parte forte caia na primeira cena. Uma cena com frase fica o tempo de a ler (`LER`). O ensaio do editor (`public/js/montagem-ensaio.js`) só trata do relógio, da música e dos vídeos; os tempos calculam-se no motor (`linha`) e no `LinhaMontagem::fazer`: mudar um é mudar o outro.
    **Autocolantes animados (29 dez, "que seja diretamente do painel"):** em cada cena, "+ Autocolante" abre uma janela com 32 emojis 3D animados (fogo, foguetão, robô, Pai Natal…) e escolhe-se onde aparece (em cima ou a meio, à esquerda ou à direita; `cenas[].autocolante` e `canto`, só gravados quando há um). São os Fluent Emoji Animated da Microsoft, licença MIT (uso comercial sem créditos; o aviso está em `modelos/autocolantes/LICENSE.txt`); os da Google (Noto) não servem: a CC BY obriga a pôr créditos. Lista em `App\Support\Autocolantes`; cada um é uma folha WebP com oito quadros de 256 px por linha e em `amostras.webp` está uma linha por autocolante, **pela ordem da lista**. É o motor que os desenha por cima de qualquer estilo (`autocolante` em `montagem-motor.js`). **A IA nunca os escolhe** ("A IA monta" mantém os que a pessoa pôs).
    Redes: `Post::REDES_VIDEO` (Reels, com `share_to_feed=true`; Facebook em `/videos`; LinkedIn à mão) — **por testar na Meta** (falta o token). Não vai por email aos parceiros e a IA não o faz nem o refaz ("Pedir alteração" = alguém edita). Na janela "+ Adicionar vídeos ou fotos", "Carregar do computador" abre logo o explorador de ficheiros (28 dez, a pedido): as fotos entram na montagem, os vídeos ficam escolhidos quando estiverem preparados, e tudo fica também na biblioteca, com a descrição tirada do nome do ficheiro (ou do nome do post, se for "IMG_2034"); `public/js/enviar-video.js` é partilhado com a Biblioteca. As músicas também se carregam do computador sem sair do editor (`<x-carregar-musica>`, `public/js/musica.js`; no editor de vídeo e nas opções do Reel): ficam em `/musicas`, com o nome do ficheiro, e logo escolhidas. **"A IA monta" (fase 2, 28 dez):** caixa no passo 1 do editor (pedido em texto e 15/30/45/60 s; `posts.montagem.ia`, `Ia\MontagemIa`): a IA vê quadros das cenas já escolhidas (4 por vídeo, 8 nos compridos, 1 por foto, juntos em até 2 folhas de 5×5 com o número da cena e o segundo) e propõe ordem, cortes, frases, enquadramento e abertura. É só uma proposta: preenche o editor, com "Desfazer", e nada se grava sem "Guardar". Não ouve som nem escolhe a música, o fecho ou vídeos que a pessoa não pôs; o editor diz o que ficou de fora. As frases passam pelo revisor de português (se falhar, ficam as que havia). Na legenda, "Escrever com IA" recebe a abertura e as frases do vídeo (`EDITOR.contexto`).
    **Opções (17 dez):** no passo "Publicação" do editor, com a rede Reels marcada (`design.reel`, `PostRenderer::opcoesReel`): animação Subir (fundo a aproximar, texto a subir), Deslizar (fundo a correr, título da esquerda e texto da direita) ou Suave (fundo a afastar, tudo a aparecer devagar) — `REEL_ESTILOS`/`REEL_ENTRADAS`; 10 ou 15 s; e a música. **Músicas dos Reels** (`/musicas`, tabela `musicas`, ficheiros em `public/imagens-posts/musicas/`; separador na Biblioteca e ligação no editor): a equipa carrega músicas livres de direitos (MP3/M4A/AAC/WAV/OGG, até 100 MB desde 29 dez (`Musica::MAX_BYTES`), enviadas aos bocados de 4 MB como os vídeos (`musicas.bocados`, `enviarAosBocados`) porque o servidor só aceita 20 MB por pedido; o tipo verdadeiro do ficheiro é verificado); a música repete-se se for curta e entra/sai devagar; sem música = silêncio. As músicas do Instagram não se podem usar pela API. Capa do Reel = o fim do vídeo, com o post completo (`thumb_offset`). A IA mantém as opções ao refazer.
  - **Biblioteca da NEXUS** (`/biblioteca`, fora do menu lateral a pedido, confirmado a 28 dez: não a voltar a pôr; tabela `imagens_biblioteca`, ficheiros em `public/imagens-posts/biblioteca/`): fotos próprias, produtos e logótipos; a IA usa primeiro estas (fotos de fundo e "montra" com produto + parceiro).
    **Vídeos (28 dez):** tipo "video" na mesma tabela (`ImagemBiblioteca::VIDEO`; `SECCOES` = tudo, `TIPOS` = só imagens), para guardar pequenos vídeos da equipa e fazer montagens (posts em vídeo). MP4/MOV/M4V/3GP/WEBM, até 500 MB e 5 min. O envio vai em bocados de 4 MB (`public/js/biblioteca.js` → `VideosBibliotecaController`; o limite de 20 MB por pedido do servidor não mudou) para `storage/app/videos`; `php artisan biblioteca:videos` (cron a cada minuto) converte com o ffmpeg para MP4 H.264 até 1080p e 30 fps, passa HDR a cores normais, tira a localização, faz a capa e apaga o ficheiro enviado (`App\Services\VideosBiblioteca`; colunas `estado` pronto/a_preparar/falhou, `enviado`, `capa`, `duracao`). Recusa novos envios se o disco ficar com menos de 5 GB livres. A IA e os campos dos posts com imagem não usam vídeos. `App\Support\Ffmpeg` = onde está o ffmpeg/ffprobe.
  - Fotos de fundo grátis: **Pixabay** (`PIXABAY_CHAVE`; o Pexels suspendeu chaves novas, mas `PEXELS_CHAVE` também funciona e tem prioridade): botão "Procurar imagem" no editor e foto automática nos posts da IA (a IA dá as palavras em inglês).
  **PT-PT obrigatório e sem falhas**: todos os textos da IA passam por um revisor de português europeu (2.ª chamada) e pela lista fixa `App\Support\PortuguesPt`.
  **Peças da IA (25 nov)** em `app/Services/Ia/`: `ClienteIa` (ligação à IA, `configurado()`, revisor de português `rever()`),
  `InstrucoesIa` (empresa, regras do post, catálogo da biblioteca), `PostWriter` (criar/rever posts e a legenda),
  `IdeiasCalendario` (temas do calendário), `FotosIa` (escolher foto e pesquisas em inglês) e `ResumoNoticias`.
  Email ao aprovador quando há post para aprovar: Microsoft 365 pela API Graph (`MSGRAPH_*` no `.env`), com botões "Aprovar" e
  "Pedir alteração" (`EmailDecisionController`): links assinados, válidos 7 dias e só para aquela versão do post, que abrem
  uma página de confirmação (o M365 abre os links para os verificar, por isso abrir o link nunca decide nada).
  Estas funcionalidades foram feitas diretamente no servidor a 28 out 2026 e depois trazidas para o Git: **alterações ao código devem passar sempre pelo repositório**.
- **Módulo do portal (desde 15 dez 2026):** o painel está em https://infra.nexus-solutions.pt:9443/redes-sociais (também de fora
  da rede) e entra-se pelo **login do portal** (email + palavra-passe + código), como a Nexus Infra, o Suporte e a Knowledgebase.
  Com `PORTAL_LIGADO=true` no .env: a sessão é a do portal (redis, cookie `nexus-infra-session`, mesma `APP_KEY`, guard `web` →
  `App\Models\UtilizadorSuite`, tabela `utilizadores` da base `nexus_ops`, lida pela conta só de leitura `nexus_social_leitura`, que
  não vê as palavras-passe); `App\Http\Middleware\EntrarPeloPortal` aceita quem está ativo, não é cliente, tem o acesso
  `redes-sociais` (tabelas `aplicacoes`/`acessos`) e não mudou a palavra-passe depois de entrar, e liga-o à conta local com o
  mesmo email (guard `painel`, tabela `users`; criada na 1.ª vez; nome e admin vêm do portal). Os acessos dão-se na Gestão do
  portal; o login e "A minha conta" do painel deixam de se usar (a página Utilizadores foi apagada a 17 dez) (16 dez: `/conta` leva ao portal; o nome e as iniciais na barra lateral não são ligação). Sem `PORTAL_LIGADO` tudo
  volta ao login próprio. Apache: `/etc/apache2/nexus-suite/nexus-redes-sociais.conf` (gerado pelo instalar-servidor.sh e
  incluído por uma linha `IncludeOptional` no vhost 443 de `nexus-ops.conf`); a porta 8091 só encaminha para o novo endereço.
- **Servidor (instalado a 27 out 2026):** antes em http://192.168.1.69:8091 (só rede interna; hoje encaminha para o portal).
  Ubuntu 24.04, servidor partilhado com outras apps (nexus-ops, nexus-tempos, portal, advocacia): **não mexer nelas**.
  Pasta `/var/www/nexus-redes-sociais`, utilizador `app-social`, pool PHP-FPM próprio, PostgreSQL (base `nexus_social`),
  Apache em `sites-available/nexus-redes-sociais.conf` (porta 8091).
  Acesso SSH: `ssh -i ~/.ssh/nexus_painel dev@192.168.1.69` (chave criada para isto; a `nexus_prod` é de outra coisa).
  Atualizar: empacotar `painel-laravel` (sem vendor/.env/sqlite), copiar para `~/painel-deploy` (pasta 700 da conta `dev`; **nunca `/tmp`**,
  que é de todas as contas: o script corre como root) e correr `sudo bash instalar-servidor.sh ~/painel-deploy/painel.tgz` (mantém .env e dados).
  A palavra-passe do sudo vai pela entrada do ssh, nunca dentro do comando (ficava visível no `ps`).
  **Segurança (18 dez):** bibliotecas atualizadas (`composer update`; ver falhas com `composer audit`); limite de píxeis em todos os uploads
  (`ImagensSeguras`); respostas dos feeds até 8 MB (`EnderecoPublico::comLimite`); o ffmpeg recebe o formato da música (`Musica::opcoesFfmpeg`);
  cabeçalhos `X-Frame-Options`, `nosniff` e `Referrer-Policy` em /redes-sociais; composer do servidor em `/var/cache/nexus-redes-sociais`.
  No servidor, os comandos do Claude correm com `sudo -u app-social php artisan ...` dentro da pasta.
  Permissões (padrão da advocacia): código `root:app-social` só de leitura para a app; a app só escreve em `storage/`, `bootstrap/cache/` e `public/imagens-posts/`.
  O browser das imagens corre como `app-render` (sem acesso ao `.env` nem ao código), via sudo restrito a esse binário
  (`/etc/sudoers.d/nexus-redes-sociais-render`), numa pasta partilhada `/var/lib/nexus-render/trabalho` (`RENDER_UTILIZADOR`, `RENDER_PASTA`).
  O Chrome atualiza-se sozinho à segunda-feira (`deploy/atualizar-chrome.sh`, cron como root).
  Nota: o `instalar-servidor.sh` que corre é o que já está no servidor; quando o próprio script muda, correr a instalação duas vezes.
  Ficheiros apagados no git saem também do servidor (desde 24 nov): o script guarda a lista do que cada deploy instala
  em `/var/lib/nexus-redes-sociais-deploy/ficheiros` (só do root) e apaga o que vinha no deploy anterior e já não vem.
  Só apaga ficheiros dessa lista: `.env`, uploads (`public/imagens-posts`), `storage` e `vendor` nunca são tocados.
  Para o tinker como app-social usar um HOME temporário: `H=$(sudo -u app-social mktemp -d); sudo -u app-social env HOME=$H php artisan tinker`.

## Próximos passos / em aberto
- Receber o logótipo em alta resolução e, se possível, fundos sem texto dos posts atuais.
- Decidir a IA de imagens (OpenAI ou Google) e obter a chave quando sair da fase de testes.
- Definir quem aprova e por onde (painel web, email, Teams ou WhatsApp).
- Decidido: **1 post por semana** (os avisos de fecho e feriados são extra). Reels: vídeo animado feito a partir do post (16 dez).
- Fase seguinte: app na Meta for Developers e API do Instagram/Facebook. Depois o LinkedIn (Community Management API).
- O Claude Motion (animações em MP4, planos Team/Enterprise) pode servir para Reels.
- Repositório Git: https://github.com/Nexus-Developer1/Nexus-Redes-Sociais (privado, ramo `main`; transferido da conta Rui-Moreira06). Nunca enviar `.env`, bases de dados nem palavras-passe.
