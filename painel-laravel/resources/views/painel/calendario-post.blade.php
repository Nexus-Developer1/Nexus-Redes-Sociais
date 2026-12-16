{{-- Um post no calendário: a hora (pequena) e o título, com a cor do estado. Abre o editor. --}}
<a class="cal-post estado-{{ $p->status }}" href="{{ route('posts.edit', $p) }}" @if (! empty($escondido)) hidden @endif
   title="{{ $p->scheduled_at->format('H:i') }} · {{ $p->title }} · {{ $p->statusLabel() }} · {{ implode(', ', $p->networks ?? []) }}">
    <span class="cal-hora">{{ $p->scheduled_at->format('H:i') }}</span> {{ $p->title }}
</a>
