<?php

namespace Tests\Feature;

use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ReagendarTest extends TestCase
{
    use RefreshDatabase;

    private function novo(string $titulo, string $quando, string $estado = Post::PENDING, string $modelo = 'dica'): Post
    {
        return Post::create(['title' => $titulo, 'networks' => ['Instagram'], 'status' => $estado,
            'scheduled_at' => Carbon::parse($quando), 'design' => ['modelo' => $modelo]]);
    }

    public function test_posts_por_aprovar_cuja_hora_passou_vao_para_o_proximo_dia_livre(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 14:00')); // quinta-feira
        $a = $this->novo('Risco de cadeia de abastecimento', '2026-12-16 10:00');
        $b = $this->novo('WhatsApp e IA', '2026-12-16 10:00');
        $this->novo('Já marcado na sexta', '2026-12-18 11:00', Post::APPROVED);
        $aviso = $this->novo('Aviso Natal', '2026-12-16 10:00', Post::PENDING, 'aviso');
        $evento = $this->novo('Workshop', '2026-12-16 10:00', Post::PENDING, 'evento');
        $aprovado = $this->novo('Aprovado', '2026-12-17 10:00', Post::APPROVED);
        $futuro = $this->novo('Futuro', '2026-12-22 10:00');

        $this->artisan('post:reagendar')->assertSuccessful();

        // sexta já tem um post e o fim de semana não conta: segunda e terça, à mesma hora
        $this->assertSame('2026-12-21 10:00', $a->refresh()->scheduled_at->format('Y-m-d H:i'));
        // terça já tem o "Futuro": quarta (o 24 não é feriado; o 25 é)
        $this->assertSame('2026-12-23 10:00', $b->refresh()->scheduled_at->format('Y-m-d H:i'));
        $this->assertSame(Post::PENDING, $a->status); // continua à espera de aprovação
        $this->assertSame('auto_rescheduled', $a->reviews()->first()->action);
        $this->assertStringContainsString('passou sem aprovação', $a->reviews()->first()->comment);
        // avisos, eventos, aprovados e futuros não mudam
        $this->assertSame('2026-12-16 10:00', $aviso->refresh()->scheduled_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-16 10:00', $evento->refresh()->scheduled_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-17 10:00', $aprovado->refresh()->scheduled_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-22 10:00', $futuro->refresh()->scheduled_at->format('Y-m-d H:i'));

        // no histórico do cartão
        $this->actingAs(\App\Models\User::factory()->create())->get('/')->assertSee('passou o post para o próximo dia livre');
    }

    public function test_salta_feriados(): void
    {
        $this->travelTo(Carbon::parse('2026-12-24 12:00')); // quinta; 25 = Natal
        $p = $this->novo('Post', '2026-12-24 10:00');

        $this->artisan('post:reagendar')->assertSuccessful();

        $this->assertSame('2026-12-28 10:00', $p->refresh()->scheduled_at->format('Y-m-d H:i'));
    }
}
