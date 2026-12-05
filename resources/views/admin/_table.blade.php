{{--
    Bendra administravimo lentelė (B1). Kvietimas:
    @include('admin._table', ['columns' => $columns, 'rows' => $rows, 'paginator' => $paginator])
    columns – antraščių tekstai; rows – eilučių sąrašas, eilutė – langelių sąrašas.
    Langelis – tekstas (automatiškai escape'inamas) arba HtmlString (pvz., nuoroda, surinkta su e()).
    paginator – neprivalomas; puslapio dydis App\Admin\PageSize::ROWS (50), nuorodos žodžiais,
    tinka ir LengthAwarePaginator, ir CursorPaginator (C3).
    „Nieko nėra“ rodoma tik kai sąrašas tikrai tuščias: jei puslapis tiesiog už ribų (tuščios eilutės,
    bet yra gretimų puslapių nuorodos), rodamos nuorodos, o ne klaidinantis „Nieko nėra“.
--}}
@php
    $hasPages = isset($paginator) && ($paginator->previousPageUrl() !== null || $paginator->nextPageUrl() !== null);
@endphp
@if (count($rows) === 0 && ! $hasPages)
    <p class="muted">{{ __('admin.table.empty') }}</p>
@elseif (count($rows) > 0)
    <div class="table-scroll">
        <table class="table">
            <thead>
                <tr>
                    @foreach ($columns as $column)
                        <th scope="col">{{ $column }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        @foreach ($row as $cell)
                            <td>{{ $cell }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif

@if ($hasPages)
    <nav class="split" aria-label="{{ __('admin.table.pages') }}">
        {{-- Tušti span laiko kairę ir dešinę: „Kitas puslapis“ visada dešinėje, net kai „Ankstesnio“ nėra. --}}
        <span>
            @if ($paginator->previousPageUrl() !== null)
                <a class="link" href="{{ $paginator->previousPageUrl() }}">{{ __('admin.table.previous') }}</a>
            @endif
        </span>
        <span>
            @if ($paginator->nextPageUrl() !== null)
                <a class="link" href="{{ $paginator->nextPageUrl() }}">{{ __('admin.table.next') }}</a>
            @endif
        </span>
    </nav>
@endif