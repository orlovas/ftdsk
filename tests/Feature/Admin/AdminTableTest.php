<?php

namespace Tests\Feature\Admin;

use App\Admin\PageSize;
use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\HtmlString;
use Tests\TestCase;

/**
 * B1 bendra lentelė: antraštės, eilutės, tuščia būsena, puslapiavimas po 50 (ir kursornis – C3).
 */
class AdminTableTest extends TestCase
{
    use CreatesAdmins;
    use RefreshDatabase;

    public function test_the_table_shows_headers_and_rows(): void
    {
        $this->view('admin._table', [
            'columns' => ['Pavadinimas', 'Būsena'],
            'rows' => [['Jonas', 'Paruošta'], ['Ona', 'Keliama']],
        ])
            ->assertSee('Pavadinimas')
            ->assertSee('Būsena')
            ->assertSee('Jonas')
            ->assertSee('Paruošta')
            ->assertSee('Ona')
            ->assertSee('Keliama');
    }

    public function test_an_empty_table_shows_the_empty_state(): void
    {
        $this->view('admin._table', ['columns' => ['Pavadinimas'], 'rows' => []])
            ->assertSee(__('admin.table.empty'))
            ->assertDontSee('<table', false);
    }

    public function test_text_cells_are_escaped(): void
    {
        $this->view('admin._table', [
            'columns' => ['Pavadinimas'],
            'rows' => [['<script>alert(1)</script>']],
        ])
            ->assertDontSee('<script>', false)
            ->assertSee('&lt;script&gt;', false);
    }

    public function test_a_link_cell_is_rendered_as_html(): void
    {
        $this->view('admin._table', [
            'columns' => ['Paskyra'],
            'rows' => [[new HtmlString('<a href="/admin/accounts/1">Jonas</a>')]],
        ])->assertSee('<a href="/admin/accounts/1">Jonas</a>', false);
    }

    public function test_pagination_links_point_to_the_neighbouring_pages(): void
    {
        $paginator = new LengthAwarePaginator([], 120, PageSize::ROWS, 2, ['path' => '/admin/albums']);

        $this->view('admin._table', [
            'columns' => ['Pavadinimas'],
            'rows' => [['Jonas']],
            'paginator' => $paginator,
        ])
            ->assertSee(__('admin.table.previous'))
            ->assertSee(__('admin.table.next'))
            ->assertSee('href="/admin/albums?page=1"', false)
            ->assertSee('href="/admin/albums?page=3"', false);
    }

    public function test_a_single_page_has_no_pagination_links(): void
    {
        $paginator = new LengthAwarePaginator([], 10, PageSize::ROWS, 1, ['path' => '/admin/albums']);

        $this->view('admin._table', [
            'columns' => ['Pavadinimas'],
            'rows' => [['Jonas']],
            'paginator' => $paginator,
        ])
            ->assertDontSee(__('admin.table.previous'))
            ->assertDontSee(__('admin.table.next'));
    }

    public function test_an_out_of_range_page_shows_links_instead_of_the_empty_state(): void
    {
        // Tuščios eilutės, bet sąraše įrašų yra: „Nieko nėra“ būtų netiesa, turi likti kelias atgal.
        $paginator = new LengthAwarePaginator([], 120, PageSize::ROWS, 999, ['path' => '/admin/albums']);

        $this->view('admin._table', [
            'columns' => ['Pavadinimas'],
            'rows' => [],
            'paginator' => $paginator,
        ])
            ->assertDontSee(__('admin.table.empty'))
            ->assertSee(__('admin.table.previous'))
            ->assertSee('href="/admin/albums?page=998"', false);
    }

    public function test_cursor_pagination_shows_the_next_page_link(): void
    {
        $this->createAdmin('first@example.lt');
        $this->createAdmin('second@example.lt');

        /** @var CursorPaginator<int, Admin> $paginator */
        $paginator = Admin::query()->select(['id'])->orderBy('id')->cursorPaginate(1);

        $this->view('admin._table', [
            'columns' => ['Id'],
            'rows' => [[$paginator->items()[0]->id]],
            'paginator' => $paginator,
        ])
            ->assertSee(__('admin.table.next'))
            ->assertSee('cursor=', false)
            ->assertDontSee(__('admin.table.previous'));
    }
}
