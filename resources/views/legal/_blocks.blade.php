@foreach ($blocks as $block)
    @if ($block['type'] === 'paragraph')
        <p class="legal__text">{!! $renderText($block['text']) !!}</p>
    @elseif ($block['type'] === 'item')
        <div class="legal__item">
            <p class="legal__text">
                <span class="legal__number">{{ $block['number'] }}.</span>
                {!! $renderText($block['text'], $document === 'tos' && $block['number'] === '1.3') !!}
            </p>
            @if (! empty($block['subitems']))
                <ol class="legal__sublist" role="list">
                    @foreach ($block['subitems'] as $subitem)
                        <li class="legal__text"><span class="legal__sublabel">{{ $subitem['label'] }})</span> {!! $renderText($subitem['text']) !!}</li>
                    @endforeach
                </ol>
            @endif
        </div>
    @elseif ($block['type'] === 'list')
        <ul class="legal__list">
            @foreach ($block['items'] as $item)
                <li class="legal__text">{!! $renderText($item) !!}</li>
            @endforeach
        </ul>
    @elseif ($block['type'] === 'table')
        <div class="table-scroll legal__table-wrap">
            <table class="table legal__table">
                <thead>
                    <tr>
                        @foreach ($block['headers'] as $header)
                            <th scope="col">{!! $renderText($header) !!}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($block['rows'] as $row)
                        <tr>
                            @foreach ($row as $cell)
                                <td>{!! $renderText($cell) !!}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endforeach
