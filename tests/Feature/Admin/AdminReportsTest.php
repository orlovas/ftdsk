<?php

namespace Tests\Feature\Admin;

use App\Enums\LoggedAction;
use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use App\Models\ActionLogEntry;
use App\Models\ContentReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * D-273: pranešimų apie turinį ekranai administravime – tik skaito. Sąraše be pranešėjo duomenų; kortelėje – visi laukai,
 * o jos atidarymas įrašomas į žurnalą (D-205). E1 rodo naujų pranešimų skaičių.
 */
class AdminReportsTest extends TestCase
{
    use CreatesAdmins;
    use CreatesPhotographers;
    use RefreshDatabase;

    public function test_the_list_shows_new_reports_first_without_reporter_data(): void
    {
        $old = $this->report(ReportStatus::Rejected, now()->subDay());
        $new = $this->report(ReportStatus::New, now()->subDays(2));
        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/reports')
            ->assertOk()
            ->assertSeeInOrder([$new->id, $old->id])
            ->assertDontSee('ona@example.lt')
            ->assertDontSee('Paaiškinimas');

        $this->get('/admin/reports?status=new')->assertOk()->assertSee($new->id)->assertDontSee($old->id);
        $this->get('/admin')->assertOk()->assertSee('Nauji pranešimai apie turinį')->assertSee(route('admin.reports', ['status' => 'new']), false);
    }

    public function test_the_card_shows_every_field_and_the_view_is_logged(): void
    {
        $album = $this->album($this->account('jonas'), 'Vestuvės');
        $report = $this->report(ReportStatus::New, now(), $album->id, ReportCategory::Csam);
        $admin = $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/reports/'.$report->id)
            ->assertOk()
            ->assertSee('ona@example.lt')
            ->assertSee('Ona Žėrutė')
            ->assertSee("Paaiškinimas\nantra eilutė")
            ->assertSee('https://example.com/x')
            ->assertSee($album->id)
            ->assertSee('skubu');

        $entry = ActionLogEntry::query()->where('action', LoggedAction::ViewReport->value)->sole();
        $this->assertSame($admin->id, $entry->actor_id);
        $this->assertSame('content_report', $entry->target_type);
        $this->assertSame($report->id, $entry->target_id);

        $this->get('/admin/reports/01jzzzzzzzzzzzzzzzzzzzzzzz')->assertNotFound();
    }

    private function report(ReportStatus $status, \DateTimeInterface $at, ?string $albumId = null, ReportCategory $category = ReportCategory::Other): ContentReport
    {
        $report = ContentReport::query()->create([
            'url' => 'https://example.com/x',
            'album_id' => $albumId,
            'category' => $category,
            'explanation' => "Paaiškinimas\nantra eilutė",
            'reporter_name' => 'Ona Žėrutė',
            'reporter_email' => 'ona@example.lt',
            'good_faith_at' => $at,
        ] + ['status' => $status]);
        $report->forceFill(['created_at' => $at])->save();

        return $report;
    }
}
