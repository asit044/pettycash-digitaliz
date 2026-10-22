<?php

namespace Tests\Feature;

use App\Enums\RequestStatus;
use App\Models\BudgetCode;
use App\Models\PettyCashRequest;
use App\Models\Setting;
use App\Models\User;
use App\Models\WaLog;
use App\Services\PettyCashService;
use App\Services\RequestNumberService;
use App\Support\Phone;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;
use Tests\TestCase;

/**
 * Covers behaviour added with the UI/UX revamp: role dashboards, user
 * management, WhatsApp number handling, Drive naming and report filters.
 */
class UiRevampTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_renders_for_every_role(): void
    {
        PettyCashRequest::factory()->create(['status' => RequestStatus::PendingReview->value]);

        foreach (['requester', 'admin', 'finance', 'head'] as $role) {
            $this->actingAs(User::factory()->{$role}()->create())
                ->get(route('dashboard'))
                ->assertOk()
                ->assertSee('Status Pengajuan');
        }
    }

    public function test_requester_dashboard_only_counts_own_requests(): void
    {
        $requester = User::factory()->requester()->create();
        PettyCashRequest::factory()->count(2)->create(['requester_id' => $requester->id]);
        PettyCashRequest::factory()->count(3)->create();

        $this->actingAs($requester);

        $counts = Volt::test('pages.dashboard')->get('counts');

        $this->assertSame(2, $counts['all']['count']);
    }

    public function test_requester_timeline_hides_budget_code_from_approval_note(): void
    {
        $requester = User::factory()->requester()->create();
        $admin = User::factory()->admin()->create();
        BudgetCode::factory()->create(['code' => 'MKT-009', 'description' => 'Promosi Rahasia']);

        $request = app(PettyCashService::class)->submit($requester, 'Cetak brosur', '500000');
        app(PettyCashService::class)->review($admin, $request, 'approve', 'MKT-009', 'Promosi Rahasia');

        $this->actingAs($requester)
            ->get(route('requests.show', ['id' => $request->id]))
            ->assertOk()
            ->assertSee('Disetujui Admin')
            ->assertDontSee('MKT-009')
            ->assertDontSee('Promosi Rahasia');
    }

    public function test_admin_review_rejects_already_reviewed_request(): void
    {
        $admin = User::factory()->admin()->create();
        $request = PettyCashRequest::factory()->processing()->create();

        $this->expectException(ValidationException::class);

        app(PettyCashService::class)->review($admin, $request, 'reject', reason: 'Terlambat');
    }

    public function test_admin_can_create_user_with_normalized_phone(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Volt::test('pages.settings.users')
            ->call('create')
            ->set('name', 'Sari Finance')
            ->set('email', 'sari@digitaliz.id')
            ->set('phone', '0812-3456-7890')
            ->set('role', 'finance')
            ->set('password', 'rahasia-panjang-123')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('users', [
            'email' => 'sari@digitaliz.id',
            'role' => 'finance',
            'phone' => '6281234567890',
        ]);
    }

    /**
     * Regression: the button once sat in the layout's header slot, outside
     * the component, so its wire:click silently did nothing.
     */
    public function test_add_user_button_is_inside_the_component(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Volt::test('pages.settings.users')
            ->assertSeeHtml('wire:click="create"')
            ->call('create')
            ->assertSet('editingId', 0)
            ->assertSee('Password awal');
    }

    public function test_admin_can_delete_an_unused_account(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $unused = User::factory()->requester()->create();

        Volt::test('pages.settings.users')
            ->call('delete', $unused->id)
            ->assertHasNoErrors();

        $this->assertModelMissing($unused);
    }

    public function test_accounts_with_history_cannot_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();
        $requester = User::factory()->requester()->create();
        BudgetCode::factory()->create(['code' => 'OPR-001']);

        $request = app(PettyCashService::class)->submit($requester, 'Ada riwayat', '50000');
        app(PettyCashService::class)->review($otherAdmin, $request, 'approve', 'OPR-001', 'Operasional');

        $this->actingAs($admin);

        foreach ([$requester, $otherAdmin] as $user) {
            Volt::test('pages.settings.users')
                ->call('delete', $user->id)
                ->assertHasErrors(['delete']);

            $this->assertModelExists($user);
        }

        $this->assertModelExists($request);
    }

    public function test_admin_cannot_delete_themselves(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Volt::test('pages.settings.users')
            ->call('delete', $admin->id)
            ->assertHasErrors(['delete']);

        $this->assertModelExists($admin);
    }

    public function test_only_admin_can_delete_accounts(): void
    {
        $target = User::factory()->requester()->create();
        $this->actingAs(User::factory()->finance()->create());

        Volt::test('pages.settings.users')->call('delete', $target->id)->assertForbidden();

        $this->assertModelExists($target);
    }

    /**
     * Regression (Tahap 3): the revision form is pre-filled with the old text,
     * so pressing "Ajukan Ulang" untouched used to send it straight back.
     */
    public function test_resubmit_requires_an_actual_revision(): void
    {
        $requester = User::factory()->requester()->create();
        $request = PettyCashRequest::factory()->needsRevision()->create([
            'requester_id' => $requester->id,
            'description' => 'Transport meeting klien',
        ]);
        $this->actingAs($requester);

        foreach (['Transport meeting klien', "  Transport   meeting klien \n"] as $unchanged) {
            Volt::test('pages.requests.show', ['id' => $request->id])
                ->set('editDescription', $unchanged)
                ->call('resubmit')
                ->assertHasErrors(['editDescription']);

            $this->assertSame(RequestStatus::NeedsRevision->value, $request->fresh()->status);
        }
    }

    public function test_resubmit_with_only_a_new_file_is_a_valid_revision(): void
    {
        $requester = User::factory()->requester()->create();
        $request = PettyCashRequest::factory()->needsRevision()->create([
            'requester_id' => $requester->id,
            'description' => 'Transport meeting klien',
        ]);
        $this->actingAs($requester);

        Volt::test('pages.requests.show', ['id' => $request->id])
            ->set('revisionInvoice', UploadedFile::fake()->create('struk-pulang.pdf', 50, 'application/pdf'))
            ->call('resubmit')
            ->assertHasNoErrors();

        $this->assertSame(RequestStatus::PendingReview->value, $request->fresh()->status);
    }

    public function test_requester_menu_badge_shows_total_requests(): void
    {
        $requester = User::factory()->requester()->create();
        PettyCashRequest::factory()->create(['requester_id' => $requester->id]);
        PettyCashRequest::factory()->needsRevision()->create(['requester_id' => $requester->id]);
        PettyCashRequest::factory()->rejected()->create(['requester_id' => $requester->id]);
        PettyCashRequest::factory()->create();
        $this->actingAs($requester);

        $item = collect(Volt::test('layout.navigation')->instance()->menu())->firstWhere('route', 'requests.index');

        $this->assertSame(3, $item['badge']);
    }

    public function test_uploaded_files_can_be_previewed_inline_by_allowed_roles_only(): void
    {
        $owner = User::factory()->requester()->create();
        $request = PettyCashRequest::factory()->create(['requester_id' => $owner->id]);
        Storage::disk('local')->put('requests/struk.pdf', "%PDF-1.4\n1 0 obj << >> endobj\ntrailer << >>\n%%EOF");
        $file = $request->files()->create([
            'type' => 'invoice', 'original_name' => 'struk.pdf',
            'storage_path' => 'requests/struk.pdf', 'uploaded_by' => $owner->id,
        ]);
        $url = route('requests.files.view', ['id' => $request->id, 'file' => $file->id]);

        foreach ([$owner, User::factory()->admin()->create(), User::factory()->finance()->create(), User::factory()->head()->create()] as $viewer) {
            $response = $this->actingAs($viewer)->get($url)->assertOk();
            $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
            $this->assertStringStartsWith('inline', $response->headers->get('Content-Disposition'));
            $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        }

        $this->actingAs(User::factory()->requester()->create())->get($url)->assertForbidden();

        $this->actingAs($owner)
            ->get(route('requests.show', ['id' => $request->id]))
            ->assertSee('Lihat');
    }

    public function test_non_previewable_content_is_never_served_inline(): void
    {
        $owner = User::factory()->requester()->create();
        $request = PettyCashRequest::factory()->create(['requester_id' => $owner->id]);
        Storage::disk('local')->put('requests/x.pdf', '<html><script>alert(1)</script></html>');
        $file = $request->files()->create([
            'type' => 'invoice', 'original_name' => 'x.pdf',
            'storage_path' => 'requests/x.pdf', 'uploaded_by' => $owner->id,
        ]);

        $this->actingAs($owner)
            ->get(route('requests.files.view', ['id' => $request->id, 'file' => $file->id]))
            ->assertStatus(415);
    }

    public function test_report_period_buttons_highlight_the_active_period(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $page = Volt::test('pages.reports.index');
        $this->assertSame('month', $page->get('activePreset'));
        $this->assertFalse($page->get('hasActiveFilters'));

        $page->call('preset', 'last-month');
        $this->assertSame('last-month', $page->get('activePreset'));
        $page->assertSeeHtml('aria-pressed="true"');

        // A hand-picked range matches no quick period: nothing is blue.
        $page->set('from', '2020-01-05');
        $this->assertNull($page->get('activePreset'));
    }

    public function test_report_reset_filters_returns_to_this_month_without_filters(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $page = Volt::test('pages.reports.index')
            ->call('preset', 'year')
            ->set('statusFilter', 'done')
            ->set('budgetCode', 'OPR-001')
            ->set('search', 'apa saja');
        $this->assertTrue($page->get('hasActiveFilters'));

        $page->call('resetFilters')
            ->assertSet('statusFilter', '')
            ->assertSet('budgetCode', '')
            ->assertSet('search', '')
            ->assertSet('from', now()->startOfMonth()->format('Y-m-d'));
        $this->assertSame('month', $page->get('activePreset'));
    }

    public function test_head_period_buttons_highlight_the_active_period(): void
    {
        $this->actingAs(User::factory()->head()->create());

        $page = Volt::test('pages.head.index');
        $this->assertSame('month', $page->get('activePreset'));

        $page->call('preset', 'year');
        $this->assertSame('year', $page->get('activePreset'));
    }

    /**
     * Regression (Tahap 6): Excel with Indonesian regional settings splits
     * CSV columns on ";", so a comma-separated file landed in column A.
     */
    public function test_csv_is_semicolon_separated_for_indonesian_excel(): void
    {
        $finance = User::factory()->finance()->create();
        $request = PettyCashRequest::factory()->done()->create([
            'nominal' => 150000,
            'description' => 'Makan siang, rapat; klien',
            'submitted_at' => now(),
        ]);

        $csv = $this->actingAs($finance)->get(route('exports.csv'))->streamedContent();
        $lines = array_values(array_filter(explode("\n", trim(ltrim($csv, "\xEF\xBB\xBF")))));

        $header = str_getcsv($lines[0], ';');
        $row = str_getcsv($lines[1], ';');

        $this->assertCount(9, $header);
        $this->assertSame('Nomor', $header[0]);
        $this->assertCount(9, $row);
        $this->assertSame($request->request_number, $row[0]);
        $this->assertSame('Makan siang, rapat; klien', $row[3]);
        $this->assertSame('150000', $row[6]);
    }

    /**
     * Regression (Tahap 6): the export links sat in the layout header slot and
     * kept the filters from page load, so the download ignored later changes.
     */
    public function test_export_links_follow_the_current_filters(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Volt::test('pages.reports.index')
            ->call('preset', 'last-month')
            ->set('statusFilter', 'done')
            ->assertSeeHtml('exports.csv?from='.now()->subMonthNoOverflow()->startOfMonth()->format('Y-m-d'))
            ->assertSeeHtml('status=done')
            ->call('resetFilters')
            ->assertDontSeeHtml('status=done');
    }

    public function test_status_badge_in_page_header_updates_after_an_action(): void
    {
        $admin = User::factory()->admin()->create();
        BudgetCode::factory()->create(['code' => 'OPR-001']);
        $request = PettyCashRequest::factory()->create(['status' => RequestStatus::PendingReview->value]);
        $this->actingAs($admin);

        Volt::test('pages.requests.show', ['id' => $request->id])
            ->assertSee('Menunggu Validasi Admin')
            ->set('budgetCode', 'OPR-001')
            ->set('budgetDescription', 'Operasional')
            ->call('review', 'approve')
            ->assertSee('Diproses Finance')
            ->assertDontSee('Menunggu Validasi Admin');
    }

    public function test_admin_cannot_demote_themselves(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Volt::test('pages.settings.users')
            ->call('edit', $admin->id)
            ->set('role', 'requester')
            ->call('save')
            ->assertHasErrors(['role']);

        $this->assertSame('admin', $admin->fresh()->role);
    }

    public function test_user_management_is_admin_only(): void
    {
        foreach (['requester', 'finance', 'head'] as $role) {
            $this->actingAs(User::factory()->{$role}()->create())
                ->get(route('settings.users'))
                ->assertForbidden();
        }

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('settings.users'))
            ->assertOk();
    }

    public function test_profile_rejects_invalid_whatsapp_number(): void
    {
        $user = User::factory()->requester()->create();
        $this->actingAs($user);

        Volt::test('profile.update-profile-information-form')
            ->set('phone', '12345')
            ->call('updateProfileInformation')
            ->assertHasErrors(['phone']);

        Volt::test('profile.update-profile-information-form')
            ->set('phone', '+62 811 2233 4455')
            ->call('updateProfileInformation')
            ->assertHasNoErrors();

        $this->assertSame('6281122334455', $user->fresh()->phone);
    }

    public function test_phone_normalization(): void
    {
        $this->assertSame('6281234567890', Phone::normalize('081234567890'));
        $this->assertSame('6281234567890', Phone::normalize('+62 812-3456-7890'));
        $this->assertSame('6281234567890', Phone::normalize('81234567890'));
        $this->assertNull(Phone::normalize(''));
        $this->assertFalse(Phone::isValid(Phone::normalize('021555')));
    }

    public function test_drive_file_name_contains_request_number(): void
    {
        $this->assertSame(
            'KC-2026-0007_invoice_struk-bensin-oktober.pdf',
            PettyCashService::driveFileName('KC-2026-0007', 'invoice', 'Struk Bensin Oktober.PDF'),
        );
    }

    public function test_used_budget_code_cannot_be_deleted(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $code = BudgetCode::factory()->create(['code' => 'OPR-777']);
        PettyCashRequest::factory()->processing()->create(['budget_code' => 'OPR-777']);

        Volt::test('pages.settings.index')
            ->call('deleteBudgetCode', $code->id)
            ->assertHasErrors(['budgetCodes']);

        $this->assertModelExists($code);
    }

    public function test_submission_retries_when_request_number_collides(): void
    {
        $existing = PettyCashRequest::factory()->create(['request_number' => 'KC-2026-0001']);

        // First call returns a number another submission just took (race).
        $this->app->instance(RequestNumberService::class, new class extends RequestNumberService
        {
            private int $calls = 0;

            public function next(): string
            {
                return ++$this->calls === 1 ? 'KC-2026-0001' : 'KC-2026-0002';
            }
        });

        $request = app(PettyCashService::class)->submit(User::factory()->requester()->create(), 'Bersamaan', '10000');

        $this->assertSame('KC-2026-0002', $request->request_number);
        $this->assertSame('KC-2026-0001', $existing->fresh()->request_number);
    }

    public function test_request_number_keeps_counting_past_9999(): void
    {
        $year = now()->format('Y');
        PettyCashRequest::factory()->create(['request_number' => "KC-{$year}-9999"]);
        PettyCashRequest::factory()->create(['request_number' => "KC-{$year}-10000"]);

        $this->assertSame("KC-{$year}-10001", app(RequestNumberService::class)->next());
    }

    public function test_archive_search_and_export_use_same_filter(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $budi = User::factory()->requester()->create(['name' => 'Budi Arsip']);
        $match = PettyCashRequest::factory()->create(['requester_id' => $budi->id, 'submitted_at' => now()->subYear()]);
        $other = PettyCashRequest::factory()->create(['submitted_at' => now()]);

        $component = Volt::test('pages.reports.index')
            ->call('preset', 'all')
            ->set('search', 'Budi Arsip');

        $component->assertSee($match->request_number)->assertDontSee($other->request_number);
        $this->assertStringContainsString('q=Budi', $component->get('exportQuery'));

        $csv = $this->get(route('exports.csv').'?'.$component->get('exportQuery'))->streamedContent();
        $this->assertStringContainsString($match->request_number, $csv);
        $this->assertStringNotContainsString($other->request_number, $csv);
    }

    public function test_demo_seeder_covers_every_status_without_real_notifications(): void
    {
        $this->seed(DemoSeeder::class);

        foreach (RequestStatus::cases() as $status) {
            $this->assertTrue(
                PettyCashRequest::query()->where('status', $status->value)->exists(),
                "Demo data has no request with status {$status->value}."
            );
        }

        $this->assertFalse(PettyCashRequest::query()->where('submitted_at', '>', now())->exists());
        $this->assertSame(0, WaLog::query()->where('status', 'failed')->count());

        // Re-running must not duplicate data.
        $count = PettyCashRequest::query()->count();
        $this->seed(DemoSeeder::class);
        $this->assertSame($count, PettyCashRequest::query()->count());
    }

    public function test_base_seeder_creates_core_accounts_without_dummy_requesters(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(
            ['admin@digitaliz.id', 'finance@digitaliz.id', 'hengki@digitaliz.id'],
            User::query()->orderBy('email')->pluck('email')->all()
        );
        $this->assertSame(5, BudgetCode::query()->count());
        $this->assertSame('Hengki', Setting::get('signer_name'));
    }

    public function test_reports_filter_by_budget_code(): void
    {
        $this->actingAs(User::factory()->finance()->create());
        $match = PettyCashRequest::factory()->processing()->create(['budget_code' => 'ICT-001', 'nominal' => 100000, 'submitted_at' => now()]);
        PettyCashRequest::factory()->processing()->create(['budget_code' => 'OPR-001', 'nominal' => 900000, 'submitted_at' => now()]);

        $component = Volt::test('pages.reports.index')->set('budgetCode', 'ICT-001');

        $this->assertSame(1, $component->get('totals')['count']);
        $this->assertSame(100000.0, $component->get('totalNominal'));
        $this->assertStringContainsString('budget_code=ICT-001', $component->get('exportQuery'));
        $component->assertSee($match->request_number);
    }
}
