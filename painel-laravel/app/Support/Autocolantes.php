<?php

namespace App\Support;

/**
 * Autocolantes animados para as cenas das montagens (29 dez): os Fluent Emoji da Microsoft, com licença MIT (uso comercial
 * sem créditos nos posts; o aviso está em public/modelos/autocolantes/LICENSE.txt). É sempre a pessoa que os escolhe.
 *
 * Cada ficheiro <chave>.webp é uma folha com oito quadros de 256 px por linha, a 24 por segundo. Em amostras.webp está uma
 * linha por autocolante, pela ordem da lista, para a janela de escolher.
 */
final class Autocolantes
{
    /** quadros: quantos tem a animação; desde: por qual começa, quando os primeiros têm pouco que ver. */
    public const LISTA = [
        'fogo' => ['nome' => 'Fogo', 'quadros' => 48],
        'foguetao' => ['nome' => 'Foguetão', 'quadros' => 73],
        'raio' => ['nome' => 'Raio', 'quadros' => 72],
        'estrela' => ['nome' => 'Estrela', 'quadros' => 72],
        'cem' => ['nome' => '100', 'quadros' => 48],
        'coracao' => ['nome' => 'Coração', 'quadros' => 73],
        'coracao-verde' => ['nome' => 'Coração verde', 'quadros' => 72],
        'olhos' => ['nome' => 'Olhos', 'quadros' => 49],
        'uau' => ['nome' => 'Uau', 'quadros' => 71],
        'espanto' => ['nome' => 'Espanto', 'quadros' => 73],
        'oculos' => ['nome' => 'Óculos de sol', 'quadros' => 73],
        'festa' => ['nome' => 'Festa', 'quadros' => 73],
        'fixe' => ['nome' => 'Fixe', 'quadros' => 51],
        'aplausos' => ['nome' => 'Aplausos', 'quadros' => 28],
        'maos' => ['nome' => 'Mãos no ar', 'quadros' => 44],
        'forca' => ['nome' => 'Força', 'quadros' => 72],
        'acordo' => ['nome' => 'Aperto de mão', 'quadros' => 64],
        'ola' => ['nome' => 'Olá', 'quadros' => 49],
        'robo' => ['nome' => 'Robô', 'quadros' => 52],
        'maquina' => ['nome' => 'Máquina fotográfica', 'quadros' => 61],
        'telefone' => ['nome' => 'Telefone', 'quadros' => 72],
        'calendario' => ['nome' => 'Calendário', 'quadros' => 43],
        'despertador' => ['nome' => 'Despertador', 'quadros' => 37],
        'cafe' => ['nome' => 'Café', 'quadros' => 72],
        'confetis' => ['nome' => 'Confetis', 'quadros' => 61, 'desde' => 44],
        'brinde' => ['nome' => 'Brinde', 'quadros' => 65],
        'bolo' => ['nome' => 'Bolo de anos', 'quadros' => 72],
        'natal' => ['nome' => 'Árvore de Natal', 'quadros' => 72],
        'pai-natal' => ['nome' => 'Pai Natal', 'quadros' => 73],
        'neve' => ['nome' => 'Boneco de neve', 'quadros' => 72],
        'abobora' => ['nome' => 'Abóbora', 'quadros' => 73],
        'sol' => ['nome' => 'Sol', 'quadros' => 72],
    ];

    /** Onde aparecem: longe das frases e dos botões do Instagram. */
    public const CANTOS = [
        'cima-direita' => 'Em cima, à direita',
        'cima-esquerda' => 'Em cima, à esquerda',
        'meio-direita' => 'A meio, à direita',
        'meio-esquerda' => 'A meio, à esquerda',
    ];

    /**
     * O que o motor precisa de saber para os desenhar.
     *
     * @param  string  $pasta  o endereço da pasta dos modelos, com a barra no fim
     * @return array<string, array{nome: string, quadros: int, desde?: int, url: string}>
     */
    public static function paraMotor(string $pasta): array
    {
        return collect(self::LISTA)->map(fn (array $a, string $chave) => $a + ['url' => "{$pasta}autocolantes/{$chave}.webp"])->all();
    }
}
