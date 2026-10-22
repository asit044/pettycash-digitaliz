<?php

namespace Database\Seeders;

use App\Contracts\Drive;
use App\Contracts\WhatsAppSender;
use App\Enums\RequestFileType;
use App\Models\BudgetCode;
use App\Models\Setting;
use App\Models\User;
use App\Services\Drive\NullDriveService;
use App\Services\PettyCashService;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

/**
 * Data contoh untuk demo UI/UX sebelum deploy.
 *
 *   php artisan db:seed --class=DemoSeeder
 *
 * Membuat akun demo untuk keempat peran (password: "password") dan
 * ±14 pengajuan di semua status, dijalankan lewat alur asli aplikasi
 * sehingga linimasa, kode anggaran, dan berkas terlihat realistis.
 * WhatsApp & Google Drive dimatikan selama seeding: tidak ada pesan
 * sungguhan yang terkirim. Aman dijalankan ulang (dilewati bila sudah ada).
 */
class DemoSeeder extends Seeder
{
    private PettyCashService $service;

    /** Real wall-clock time, captured before any time travel. */
    private Carbon $realNow;

    /** @var array<int, string> */
    private array $tempFiles = [];

    public function run(): void
    {
        $this->realNow = now()->copy();

        if (app()->isProduction()) {
            $this->command?->error('DemoSeeder tidak boleh dijalankan di production.');

            return;
        }

        $this->silenceIntegrations();
        $this->service = app(PettyCashService::class);

        $admin = $this->user('admin@digitaliz.id', 'Admin Digitaliz', 'admin', '6281234567801');
        $finance = $this->user('finance@digitaliz.id', 'Finance Digitaliz', 'finance', '6281234567802');
        $this->user('hengki@digitaliz.id', 'Hengki (Head of Digitaliz)', 'head', '6281234567803');
        $rina = $this->user('pengaju@digitaliz.id', 'Rina Wulandari', 'requester', '6281234567811');
        $dimas = $this->user('dimas@digitaliz.id', 'Dimas Pratama', 'requester', '6281234567812');
        $sari = $this->user('sari@digitaliz.id', 'Sari Anggraini', 'requester', null);

        if ($rina->requests()->exists()) {
            $this->command?->info('Data demo sudah ada, dilewati.');

            return;
        }

        $this->budgetCodes();
        Setting::get('signer_name') ?? Setting::set('signer_name', 'Hengki');
        Setting::get('signer_title') ?? Setting::set('signer_title', 'Head of Digitaliz');
        Setting::get('company_name') ?? Setting::set('company_name', 'Digitaliz');

        $now = $this->realNow->copy();

        // Selesai (beberapa bulan terakhir)
        $this->flow($rina, 'Transport meeting klien PT Sinar Jaya (Grab PP)', 185000, $now->copy()->subDays(52), [
            ['approve', $admin, 'LOG-001', 'Logistik & Transport', 3],
            ['paid', $finance, 26],
        ]);
        $this->flow($dimas, 'Langganan Canva Pro tim desain (1 bulan)', 165000, $now->copy()->subDays(40), [
            ['approve', $admin, 'ICT-001', 'Langganan software desain', 2],
            ['paid', $finance, 22],
        ]);
        $this->flow($sari, 'Konsumsi rapat koordinasi bulanan (12 orang)', 540000, $now->copy()->subDays(18), [
            ['revise', $admin, 'Mohon lampirkan struk dari restoran, bukan foto menu.', 4],
            ['resubmit', 'Konsumsi rapat koordinasi bulanan (12 orang) — struk terlampir', 20],
            ['approve', $admin, 'OPR-001', 'Konsumsi rapat', 3],
            ['paid', $finance, 24],
        ]);
        $this->flow($rina, 'Cetak banner & roll-up untuk event Digitaliz Expo', 1250000, $now->copy()->subDays(5), [
            ['approve', $admin, 'MKT-001', 'Materi promosi event', 5],
            ['paid', $finance, 30],
        ]);

        // Diproses Finance
        $this->flow($dimas, 'Pembelian mouse & keyboard pengganti (rusak)', 475000, $now->copy()->subDays(4), [
            ['approve', $admin, 'ICT-001', 'Perangkat pendukung kerja', 6],
        ]);
        $this->flow($rina, 'Ongkir pengiriman dokumen kontrak ke Surabaya', 68000, $now->copy()->subDays(2), [
            ['approve', $admin, 'LOG-001', 'Ekspedisi dokumen', 2],
        ]);
        $this->flow($sari, 'Pelatihan online "Advanced Excel" untuk tim admin', 750000, $now->copy()->subDay(), [
            ['approve', $admin, 'HRD-001', 'Pelatihan karyawan', 4],
        ]);

        // Perlu Revisi
        $this->flow($dimas, 'Bensin operasional kunjungan lapangan', 300000, $now->copy()->subDays(3), [
            ['revise', $admin, 'Nominal di struk Rp 250.000, tapi pengajuan Rp 300.000. Mohon sesuaikan atau lampirkan struk tambahan.', 5],
        ], withProof: false);

        // Ditolak
        $this->flow($rina, 'Makan siang pribadi saat WFH', 85000, $now->copy()->subDays(6), [
            ['reject', $admin, 'Pengeluaran pribadi di luar kebijakan reimbursement kantor.', 3],
        ], withProof: false);

        // Menunggu Validasi Admin (antrean)
        $this->flow($sari, 'Pembelian ATK: kertas A4, tinta printer, map', 342000, $now->copy()->subDays(2)->setTime(10, 15));
        $this->flow($dimas, 'Parkir & tol kunjungan ke kantor klien Bekasi', 96000, $now->copy()->subDay()->setTime(16, 40));
        $this->flow($rina, 'Snack untuk sesi onboarding karyawan baru', 210000, $now->copy()->subHours(5));
        $this->flow($sari, 'Domain & hosting landing page kampanye Q4', 1890000, $now->copy()->subHours(1), withProof: false);

        Carbon::setTestNow();
        array_map('unlink', array_filter($this->tempFiles, 'is_file'));

        $this->command?->info('Data demo dibuat. Login dengan password "password":');
        $this->command?->table(['Peran', 'Email'], [
            ['Admin', 'admin@digitaliz.id'],
            ['Finance', 'finance@digitaliz.id'],
            ['Head', 'hengki@digitaliz.id'],
            ['Pengaju', 'pengaju@digitaliz.id'],
            ['Pengaju', 'dimas@digitaliz.id'],
            ['Pengaju (tanpa WA)', 'sari@digitaliz.id'],
        ]);
    }

    /**
     * Submit a request at $at and replay the given steps, each offset by
     * N hours from the previous one so the timeline reads naturally.
     *
     * @param  array<int, array<int, mixed>>  $steps
     */
    private function flow(User $requester, string $description, int $nominal, Carbon $at, array $steps = [], bool $withProof = true): void
    {
        Carbon::setTestNow($at);

        $uploads = [['type' => RequestFileType::Invoice->value, 'file' => $this->pdf('invoice-'.$nominal.'.pdf', 'Invoice / Struk', $description, $nominal)]];
        if ($withProof) {
            $uploads[] = ['type' => RequestFileType::ProofTransfer->value, 'file' => $this->pdf('bukti-transfer-awal.pdf', 'Bukti Transfer Awal', $description, $nominal)];
        }

        $request = $this->service->submit($requester, $description, (string) $nominal, $uploads);

        foreach ($steps as $step) {
            // Never let a step land in the future.
            $next = now()->addHours((int) end($step));
            Carbon::setTestNow($next->greaterThan($this->realNow) ? $this->realNow->copy()->subMinutes(5) : $next);

            match ($step[0]) {
                'approve' => $this->service->review($step[1], $request->fresh(), 'approve', $step[2], $step[3]),
                'revise' => $this->service->review($step[1], $request->fresh(), 'revise', reason: $step[2]),
                'reject' => $this->service->review($step[1], $request->fresh(), 'reject', reason: $step[2]),
                'resubmit' => $this->service->resubmit($request->fresh(), $requester, $step[1]),
                'paid' => $this->service->markPaid($step[1], $request->fresh(), $this->pdf('bukti-transfer-resmi.pdf', 'Bukti Transfer Resmi', $description, $nominal)),
            };
        }
    }

    private function user(string $email, string $name, string $role, ?string $phone): User
    {
        return User::query()->firstOrCreate(['email' => $email], [
            'name' => $name,
            'role' => $role,
            'phone' => $phone,
            'password' => 'password',
            'email_verified_at' => now(),
        ]);
    }

    private function budgetCodes(): void
    {
        foreach ([
            'OPR-001' => 'Operasional & Umum',
            'MKT-001' => 'Marketing',
            'ICT-001' => 'ICT & Perangkat',
            'HRD-001' => 'HR & Pengembangan',
            'LOG-001' => 'Logistik & Transport',
        ] as $code => $description) {
            BudgetCode::query()->firstOrCreate(['code' => $code], ['description' => $description, 'is_active' => true]);
        }
    }

    /**
     * Seeding must never message real people or touch a real Drive.
     */
    private function silenceIntegrations(): void
    {
        app()->instance(WhatsAppSender::class, new class implements WhatsAppSender
        {
            public function send(string $phone, string $message): array
            {
                return ['provider_message_id' => 'demo', 'error' => null];
            }

            public function isConfigured(): bool
            {
                return false;
            }
        });

        app()->instance(Drive::class, new NullDriveService);
    }

    /**
     * A tiny but valid one-page PDF so demo attachments open in a viewer.
     */
    private function pdf(string $name, string $title, string $description, int $nominal): UploadedFile
    {
        $text = fn (string $s) => str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], iconv('UTF-8', 'ASCII//TRANSLIT', $s) ?: $s);
        $stream = sprintf(
            "BT /F1 18 Tf 60 760 Td (%s) Tj ET\nBT /F1 11 Tf 60 730 Td (%s) Tj ET\nBT /F1 11 Tf 60 710 Td (Nominal: Rp %s) Tj ET\nBT /F1 9 Tf 60 680 Td (Dokumen contoh untuk demo - bukan bukti asli.) Tj ET",
            $text($title), $text(mb_strimwidth($description, 0, 80, '...')), number_format($nominal, 0, ',', '.'),
        );

        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n{$object}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        $pdf .= "trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";

        $path = tempnam(sys_get_temp_dir(), 'demo');
        file_put_contents($path, $pdf);
        $this->tempFiles[] = $path;

        return new UploadedFile($path, $name, 'application/pdf', null, true);
    }
}
