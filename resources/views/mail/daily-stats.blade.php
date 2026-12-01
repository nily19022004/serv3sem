<div class="container">
    <h3>Статистика за {{ today()->format('d.m.Y') }}</h3>
    <p>Всего просмотров статей: <b>{{ $totalViews }}</b></p>
    <p>Новых комментариев: <b>{{ $commentsCount }}</b></p>

    @if ($viewsByUrl->isNotEmpty())
        <p>Просмотры по страницам:</p>
        <ul>
            @foreach ($viewsByUrl as $row)
                <li>/{{ $row->url }} — {{ $row->views }}</li>
            @endforeach
        </ul>
    @endif
</div>