<?php

/*
 * Portal da NEXUS (Technical Suite): https://infra.nexus-solutions.pt:9443/portal.
 * Com o portal ligado, o painel não tem login próprio: entra-se no portal (email, palavra-passe e código por email) e o
 * painel lê a sessão partilhada da suite (mesmo APP_KEY, cookie e Redis que as outras aplicações). Só entra quem tem
 * esta aplicação atribuída no portal (tabela `acessos`, pela chave). Desligado (local e testes), vale o login do painel.
 */
return [
    'ligado' => (bool) env('PORTAL_LIGADO', false),

    'url' => rtrim(env('PORTAL_URL', 'https://infra.nexus-solutions.pt:9443/portal'), '/'),

    // Chave com que o painel está registado no portal (tabela `aplicacoes`)
    'chave' => env('PORTAL_CHAVE', 'redes-sociais'),

    // Ligação à base da suite (utilizadores, aplicações e acessos), em config/database.php
    'ligacao' => 'suite',
];
