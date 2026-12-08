<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\JadwalPelayanan;
use App\Models\JawabanKuesioner;
use App\Models\KuesionerPradonasi;
use App\Models\Pemberitahuan;
use App\Models\PemesananDonor;
use App\Models\Pendonor;
use App\Models\PertanyaanKuesioner;
use App\Models\Petugas;
use App\Rules\MySqlTextBytes;
use App\Support\KuesionerPemicu;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use RuntimeException;
use Tests\TestCase;

class KuesionerTinjauanPraseleksiTest extends TestCase
{
    use RefreshDatabase;

    private const HELD_FLASH = 'Kuesioner tersimpan. Jawaban Anda perlu ditinjau Petugas sebelum kode check-in diterbitkan.';

    private const PENDING_MESSAGE = 'Kuesioner Anda sedang menunggu tinjauan Petugas. Kode check-in akan tersedia setelah tinjauan selesai.';

    private const STOPPED_MESSAGE = 'Proses donor untuk pendaftaran ini dihentikan setelah tinjauan kuesioner. Penjelasan Petugas tersedia di menu Pemberitahuan.';

    private const NOT_PENDING = 'Kuesioner ini tidak lagi menunggu tinjauan.';

    private int $sequence = 0;

    private ?PertanyaanKuesioner $heldQuestion = null;

    protected function setUp(): void
    {
        parent::setUp();

        // 2026-09-15 10:00:00 WIB.
        $this->travelTo(CarbonImmutable::parse('2026-09-15 03:00:00', 'UTC'));
    }

    public function test_non_triggering_answers_issue_code_and_record_tidak_perlu_snapshot(): void
    {
        $booking = $this->booking($this->schedule());
        $tidakMemicu = $this->question('TIDAK_MEMICU');
        $jikaYa = $this->question('JIKA_YA');

        $this->submit($booking, [$tidakMemicu->id_pertanyaan => 'YA', $jikaYa->id_pertanyaan => 'TIDAK'])
            ->assertRedirect(route('pendonor.kode-checkin.show', $booking))
            ->assertSessionHas('success', 'Kuesioner dan kode check-in berhasil disimpan.');

        $booking->refresh();
        $this->assertMatchesRegularExpression('/\AUDD-[0-9A-F]{12}\z/', $booking->kode_checkin);
        $this->assertSame('TERJADWAL', $booking->status_pemesanan);
        $this->assertSame('TIDAK_PERLU', $booking->kuesionerPradonasi->status_tinjauan);
        $this->assertNull($booking->kuesionerPradonasi->id_petugas_peninjau);
        $this->assertSame(
            ['TIDAK_MEMICU', 'TIDAK_MEMICU'],
            $this->snapshot($booking, 'hasil_evaluasi_pemicu')
        );
        $this->assertSame(
            ['TIDAK_MEMICU', 'JIKA_YA'],
            $this->snapshot($booking, 'konfigurasi_pemicu_saat_kirim')
        );
    }

    public function test_jika_tidak_answer_tidak_holds_code_but_ya_does_not(): void
    {
        $schedule = $this->schedule();
        $merasaSehat = $this->question('JIKA_TIDAK');
        $held = $this->booking($schedule);
        $notHeld = $this->booking($schedule);

        $this->submit($held, [$merasaSehat->id_pertanyaan => 'TIDAK'])
            ->assertRedirect(route('pendonor.kode-checkin.show', $held))
            ->assertSessionHas('success', self::HELD_FLASH);
        $this->submit($notHeld, [$merasaSehat->id_pertanyaan => 'YA'])
            ->assertSessionHas('success', 'Kuesioner dan kode check-in berhasil disimpan.');

        $held->refresh();
        $this->assertNull($held->kode_checkin);
        $this->assertSame('TERJADWAL', $held->status_pemesanan);
        $this->assertSame('MENUNGGU_TINJAUAN', $held->kuesionerPradonasi->status_tinjauan);
        $this->assertSame(['MEMICU'], $this->snapshot($held, 'hasil_evaluasi_pemicu'));
        $this->assertNotNull($notHeld->fresh()->kode_checkin);
        $this->assertSame('TIDAK_PERLU', $notHeld->fresh()->kuesionerPradonasi->status_tinjauan);
        $this->assertDatabaseCount('seleksi_donor', 0);
        $this->assertDatabaseCount('pemberitahuan', 0);
    }

    public function test_unconfigured_active_question_fails_safe_as_tidak_dapat_dievaluasi(): void
    {
        $booking = $this->booking($this->schedule());
        $configured = $this->question('JIKA_YA');
        $unconfigured = $this->question(null);

        $this->submit($booking, [$configured->id_pertanyaan => 'TIDAK', $unconfigured->id_pertanyaan => 'TIDAK'])
            ->assertSessionHas('success', self::HELD_FLASH);

        $booking->refresh();
        $this->assertNull($booking->kode_checkin);
        $this->assertSame('MENUNGGU_TINJAUAN', $booking->kuesionerPradonasi->status_tinjauan);
        $this->assertSame(
            ['TIDAK_MEMICU', 'TIDAK_DAPAT_DIEVALUASI'],
            $this->snapshot($booking, 'hasil_evaluasi_pemicu')
        );
        $this->assertSame(
            ['JIKA_YA', 'BELUM_DIKONFIGURASI'],
            $this->snapshot($booking, 'konfigurasi_pemicu_saat_kirim')
        );
        $this->assertSame(0, JawabanKuesioner::query()->where('hasil_evaluasi_pemicu', 'MEMICU')->count());

        $reviewer = $this->petugas(reviewer: true);
        $this->actingAs($reviewer->akun)
            ->get(route('petugas.tinjauan-kuesioner.show', $booking))
            ->assertOk()
            ->assertSee('Perlu ditinjau (aturan belum diatur)');
    }

    public function test_text_question_configured_selalu_always_holds(): void
    {
        $booking = $this->booking($this->schedule());
        $text = $this->question('SELALU', 'TEKS');

        $this->submit($booking, [$text->id_pertanyaan => 'Catatan sintetis'])
            ->assertSessionHas('success', self::HELD_FLASH);

        $this->assertSame(['MEMICU'], $this->snapshot($booking, 'hasil_evaluasi_pemicu'));
        $this->assertNull($booking->fresh()->kode_checkin);
    }

    public function test_snapshot_is_immutable_and_not_recomputed_after_configuration_change(): void
    {
        $booking = $this->booking($this->schedule());
        $question = $this->question('TIDAK_MEMICU');
        $this->submit($booking, [$question->id_pertanyaan => 'YA']);
        $answer = JawabanKuesioner::query()->firstOrFail();

        PertanyaanKuesioner::query()->whereKey($question->id_pertanyaan)->update(['konfigurasi_pemicu' => 'JIKA_YA']);

        $this->assertSame('TIDAK_MEMICU', $answer->fresh()->hasil_evaluasi_pemicu);
        $this->assertSame('TIDAK_MEMICU', $answer->fresh()->konfigurasi_pemicu_saat_kirim);
        $this->assertSame('TIDAK_PERLU', $booking->fresh()->kuesionerPradonasi->status_tinjauan);

        try {
            $answer->update(['hasil_evaluasi_pemicu' => 'MEMICU']);
            $this->fail('Snapshot evaluasi pemicu harus immutable.');
        } catch (LogicException $exception) {
            $this->assertSame('Snapshot evaluasi pemicu tidak boleh diubah setelah tersimpan.', $exception->getMessage());
        }

        $this->assertSame('TIDAK_MEMICU', $answer->fresh()->hasil_evaluasi_pemicu);
    }

    public function test_review_routes_require_an_authorized_active_reviewer(): void
    {
        $booking = $this->heldBooking();
        $routes = [
            ['get', route('petugas.tinjauan-kuesioner.index'), []],
            ['get', route('petugas.tinjauan-kuesioner.show', $booking), []],
            ['post', route('petugas.tinjauan-kuesioner.store', $booking), ['keputusan' => 'DITOLAK', 'alasan_tinjauan' => 'x']],
        ];

        // heldBooking() masuk sebagai Pendonor; kembali menjadi tamu sebelum menguji akses tanpa login.
        $this->app['auth']->forgetGuards();

        foreach ($routes as [$method, $url, $payload]) {
            $this->{$method}($url, $payload)->assertRedirect(route('login'));
        }

        foreach ($routes as [$method, $url, $payload]) {
            foreach (['PENDONOR', 'ADMIN'] as $role) {
                $this->actingAs($this->account($role))->{$method}($url, $payload)->assertForbidden();
            }

            $this->actingAs($this->petugas(reviewer: false)->akun)->{$method}($url, $payload)
                ->assertForbidden();
            $this->actingAs($this->account('PETUGAS'))->{$method}($url, $payload)->assertStatus(409);
            $this->actingAs($this->petugas(reviewer: true, status: 'NONAKTIF')->akun)->{$method}($url, $payload)
                ->assertRedirect(route('login'));
        }

        $this->assertSame('MENUNGGU_TINJAUAN', $booking->fresh()->kuesionerPradonasi->status_tinjauan);
        $this->assertNull($booking->fresh()->kode_checkin);
        $this->assertDatabaseCount('pemberitahuan', 0);
    }

    public function test_queue_dashboard_and_other_donors_do_not_expose_answer_text(): void
    {
        $booking = $this->booking($this->schedule());
        $text = $this->question('SELALU', 'TEKS');
        $this->submit($booking, [$text->id_pertanyaan => 'JAWABAN-SENSITIF-SINTETIS']);
        $reviewer = $this->petugas(reviewer: true);
        $otherDonor = $this->booking($this->schedule())->pendonor;

        $queue = $this->actingAs($reviewer->akun)
            ->get(route('petugas.tinjauan-kuesioner.index'))
            ->assertOk()
            ->assertSee($booking->pendonor->nama_lengkap)
            ->assertDontSee('JAWABAN-SENSITIF-SINTETIS');
        $this->assertSame(1, (int) $queue->viewData('antreanAktif')->sole()->jumlah_butir_ditahan);
        $this->actingAs($reviewer->akun)
            ->get(route('petugas.home'))
            ->assertOk()
            ->assertDontSee('JAWABAN-SENSITIF-SINTETIS');
        $this->actingAs($reviewer->akun)
            ->get(route('petugas.tinjauan-kuesioner.show', $booking))
            ->assertOk()
            ->assertSee('JAWABAN-SENSITIF-SINTETIS');
        $this->actingAs($otherDonor->akun)
            ->get(route('pendonor.kuesioner.show', $booking))
            ->assertNotFound();
        $this->actingAs($otherDonor->akun)
            ->get(route('pendonor.kode-checkin.show', $booking))
            ->assertNotFound();
    }

    public function test_decision_validation_failures_do_not_mutate_anything(): void
    {
        $booking = $this->heldBooking();
        $reviewer = $this->petugas(reviewer: true);
        $questionnaireBefore = $booking->kuesionerPradonasi->getAttributes();
        $bookingBefore = $booking->getAttributes();

        foreach ([
            ['keputusan' => 'DILANJUTKAN', 'alasan_tinjauan' => '   '],
            ['keputusan' => 'LAYAK', 'alasan_tinjauan' => 'Alasan'],
            ['alasan_tinjauan' => 'Alasan'],
        ] as $payload) {
            $this->actingAs($reviewer->akun)
                ->post(route('petugas.tinjauan-kuesioner.store', $booking), $payload)
                ->assertSessionHasErrors();
        }

        $this->assertEquals($questionnaireBefore, $booking->fresh()->kuesionerPradonasi->getAttributes());
        $this->assertEquals($bookingBefore, $booking->fresh()->getAttributes());
        $this->assertDatabaseCount('pemberitahuan', 0);
    }

    public function test_reason_limit_counts_full_notification_bytes_for_ascii_and_utf8(): void
    {
        $reviewer = $this->petugas(reviewer: true);
        $capacity = MySqlTextBytes::MAX_BYTES - strlen(KuesionerPemicu::isiPemberitahuan('DITOLAK', ''));
        $utf8Exact = str_repeat('é', intdiv($capacity, 2)).($capacity % 2 === 1 ? 'a' : '');
        $cases = [
            'ascii exact' => [str_repeat('a', $capacity), true],
            'ascii over by one byte' => [str_repeat('a', $capacity + 1), false],
            'utf8 exact' => [$utf8Exact, true],
            'utf8 over by one character' => [$utf8Exact.'é', false],
        ];

        foreach ($cases as $label => [$reason, $accepted]) {
            $booking = $this->heldBooking();
            $questionnaireBefore = $booking->kuesionerPradonasi->getAttributes();
            $response = $this->actingAs($reviewer->akun)->post(route('petugas.tinjauan-kuesioner.store', $booking), [
                'keputusan' => 'DITOLAK',
                'alasan_tinjauan' => $reason,
            ]);

            if ($accepted) {
                $response->assertSessionHasNoErrors();
                $message = Pemberitahuan::query()->where('id_pendonor', $booking->id_pendonor)->sole()->isi_pesan;
                $this->assertSame(MySqlTextBytes::MAX_BYTES, strlen($message), $label);
                $this->assertSame('DITOLAK', $booking->fresh()->kuesionerPradonasi->status_tinjauan, $label);
            } else {
                $response->assertSessionHasErrors([
                    'alasan_tinjauan' => 'Alasan terlalu panjang untuk dikirim sebagai pemberitahuan kepada Pendonor.',
                ]);
                $this->assertEquals($questionnaireBefore, $booking->fresh()->kuesionerPradonasi->getAttributes(), $label);
                $this->assertSame('TERJADWAL', $booking->fresh()->status_pemesanan, $label);
                $this->assertSame(0, Pemberitahuan::query()->where('id_pendonor', $booking->id_pendonor)->count(), $label);
            }
        }
    }

    public function test_dilanjutkan_issues_code_records_review_notifies_and_allows_checkin(): void
    {
        $booking = $this->heldBooking();
        $reviewer = $this->petugas(reviewer: true);

        $this->actingAs($reviewer->akun)
            ->post(route('petugas.tinjauan-kuesioner.store', $booking), [
                'keputusan' => 'DILANJUTKAN',
                'alasan_tinjauan' => 'Klarifikasi wawancara sintetis memadai.',
            ])
            ->assertRedirect(route('petugas.tinjauan-kuesioner.show', $booking))
            ->assertSessionHas('success');

        $booking->refresh();
        $questionnaire = $booking->kuesionerPradonasi;
        $this->assertSame('DILANJUTKAN', $questionnaire->status_tinjauan);
        $this->assertSame($reviewer->id_petugas, (int) $questionnaire->id_petugas_peninjau);
        $this->assertNotNull($questionnaire->waktu_tinjauan);
        $this->assertSame('Klarifikasi wawancara sintetis memadai.', $questionnaire->alasan_tinjauan);
        $this->assertMatchesRegularExpression('/\AUDD-[0-9A-F]{12}\z/', $booking->kode_checkin);
        $this->assertSame('TERJADWAL', $booking->status_pemesanan);
        $this->assertDatabaseCount('pemberitahuan', 1);
        $this->assertDatabaseHas('pemberitahuan', [
            'id_pendonor' => $booking->id_pendonor,
            'id_petugas_pengirim' => $reviewer->id_petugas,
        ]);

        $this->actingAs($this->petugas(reviewer: false)->akun)
            ->post(route('petugas.check-in.store'), ['kode_checkin' => $booking->kode_checkin])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Check-in Pendonor berhasil.');
        $this->assertSame('CHECK_IN', $booking->fresh()->status_pemesanan);
    }

    public function test_ditunda_and_ditolak_stop_booking_without_code_selection_or_donation(): void
    {
        $reviewer = $this->petugas(reviewer: true);

        foreach (['DITUNDA', 'DITOLAK'] as $decision) {
            $booking = $this->heldBooking();
            $answersBefore = JawabanKuesioner::query()
                ->where('id_kuesioner', $booking->kuesionerPradonasi->id_kuesioner)
                ->get()->map->getAttributes()->all();

            $this->actingAs($reviewer->akun)
                ->post(route('petugas.tinjauan-kuesioner.store', $booking), [
                    'keputusan' => $decision,
                    'alasan_tinjauan' => 'Penjelasan sintetis untuk '.$decision,
                ])
                ->assertSessionHasNoErrors();

            $booking->refresh();
            $this->assertSame('DIHENTIKAN_PRASELEKSI', $booking->status_pemesanan, $decision);
            $this->assertNull($booking->kode_checkin, $decision);
            $this->assertSame($decision, $booking->kuesionerPradonasi->status_tinjauan);
            $this->assertSame(
                $answersBefore,
                JawabanKuesioner::query()
                    ->where('id_kuesioner', $booking->kuesionerPradonasi->id_kuesioner)
                    ->get()->map->getAttributes()->all()
            );

            $this->actingAs($booking->pendonor->akun)
                ->get(route('pendonor.kode-checkin.show', $booking))
                ->assertOk()
                ->assertSee(self::STOPPED_MESSAGE)
                ->assertSee('Dihentikan pada Praseleksi')
                ->assertDontSee('Selesai');
        }

        $this->assertDatabaseCount('pemberitahuan', 2);
        $this->assertDatabaseCount('seleksi_donor', 0);
        $this->assertDatabaseCount('penyumbangan', 0);
    }

    public function test_second_decision_by_another_reviewer_conflicts_without_mutation(): void
    {
        $booking = $this->heldBooking();
        $first = $this->petugas(reviewer: true);
        $second = $this->petugas(reviewer: true);

        $this->actingAs($first->akun)->post(route('petugas.tinjauan-kuesioner.store', $booking), [
            'keputusan' => 'DITOLAK', 'alasan_tinjauan' => 'Keputusan pertama.',
        ])->assertSessionHasNoErrors();
        $after = $booking->fresh()->kuesionerPradonasi->getAttributes();

        $this->actingAs($second->akun)->post(route('petugas.tinjauan-kuesioner.store', $booking), [
            'keputusan' => 'DILANJUTKAN', 'alasan_tinjauan' => 'Keputusan kedua.',
        ])->assertStatus(409)->assertSee(self::NOT_PENDING);

        $this->assertEquals($after, $booking->fresh()->kuesionerPradonasi->getAttributes());
        $this->assertNull($booking->fresh()->kode_checkin);
        $this->assertSame('DIHENTIKAN_PRASELEKSI', $booking->fresh()->status_pemesanan);
        $this->assertDatabaseCount('pemberitahuan', 1);
    }

    public function test_state_is_rechecked_at_submit_after_donor_cancels_while_review_page_is_open(): void
    {
        $booking = $this->heldBooking();
        $reviewer = $this->petugas(reviewer: true);

        $this->actingAs($reviewer->akun)
            ->get(route('petugas.tinjauan-kuesioner.show', $booking))
            ->assertOk()
            ->assertSee('Simpan Keputusan');

        $this->actingAs($booking->pendonor->akun)
            ->patch(route('pendonor.pemesanan.cancel', $booking))
            ->assertSessionHasNoErrors();

        $questionnaire = $booking->fresh()->kuesionerPradonasi;
        $this->assertSame('DIBATALKAN', $questionnaire->status_tinjauan);
        $this->assertNull($questionnaire->id_petugas_peninjau);
        $this->assertSame('Pemesanan dibatalkan oleh Pendonor.', $questionnaire->alasan_tinjauan);

        $this->actingAs($reviewer->akun)->post(route('petugas.tinjauan-kuesioner.store', $booking), [
            'keputusan' => 'DILANJUTKAN', 'alasan_tinjauan' => 'Terlambat.',
        ])->assertStatus(409);

        $this->assertSame('DIBATALKAN', $booking->fresh()->status_pemesanan);
        $this->assertNull($booking->fresh()->kode_checkin);
        $this->actingAs($reviewer->akun)
            ->get(route('petugas.tinjauan-kuesioner.index'))
            ->assertDontSee($booking->pendonor->nama_lengkap);
    }

    public function test_admin_schedule_cancellation_closes_pending_review(): void
    {
        $schedule = $this->schedule('2026-09-16');
        $booking = $this->heldBooking($schedule);
        $admin = $this->account('ADMIN');

        $this->actingAs($admin)->put(route('admin.jadwal.update', $schedule), [
            'tanggal' => '2026-09-16',
            'jam_mulai' => '08:00',
            'jam_selesai' => '17:00',
            'kapasitas' => 10,
            'status_jadwal' => 'DIBATALKAN',
        ])->assertSessionHasNoErrors();

        $this->assertSame('DIBATALKAN', $booking->fresh()->status_pemesanan);
        $this->assertSame('DIBATALKAN', $booking->fresh()->kuesionerPradonasi->status_tinjauan);
        $this->assertSame('Jadwal pelayanan dibatalkan oleh Admin.', $booking->fresh()->kuesionerPradonasi->alasan_tinjauan);

        $this->actingAs($this->petugas(reviewer: true)->akun)
            ->post(route('petugas.tinjauan-kuesioner.store', $booking), [
                'keputusan' => 'DITOLAK', 'alasan_tinjauan' => 'Terlambat.',
            ])->assertStatus(409);
    }

    public function test_dilanjutkan_is_allowed_at_exact_end_and_rejected_after_end_without_code(): void
    {
        $reviewer = $this->petugas(reviewer: true);
        $atEnd = $this->heldBooking();
        $afterEnd = $this->heldBooking();

        $this->travelTo(CarbonImmutable::parse('2026-09-15 10:00:00', 'UTC'));
        $this->actingAs($reviewer->akun)->post(route('petugas.tinjauan-kuesioner.store', $atEnd), [
            'keputusan' => 'DILANJUTKAN', 'alasan_tinjauan' => 'Tepat jam selesai.',
        ])->assertSessionHasNoErrors();
        $this->assertNotNull($atEnd->fresh()->kode_checkin);

        $this->travelTo(CarbonImmutable::parse('2026-09-15 10:00:01', 'UTC'));
        $before = $afterEnd->fresh()->kuesionerPradonasi->getAttributes();
        $this->actingAs($reviewer->akun)->post(route('petugas.tinjauan-kuesioner.store', $afterEnd), [
            'keputusan' => 'DILANJUTKAN', 'alasan_tinjauan' => 'Terlambat.',
        ])->assertSessionHasErrors([
            'keputusan' => 'Kode check-in tidak dapat diterbitkan karena waktu pelayanan sudah berakhir.',
        ]);

        $this->assertNull($afterEnd->fresh()->kode_checkin);
        $this->assertEquals($before, $afterEnd->fresh()->kuesionerPradonasi->getAttributes());
    }

    public function test_overdue_pending_case_is_listed_separately_cannot_be_no_show_and_closes_as_kedaluwarsa(): void
    {
        $reviewer = $this->petugas(reviewer: true);
        $petugas = $this->petugas(reviewer: false);
        $booking = $this->heldBooking();

        $this->actingAs($reviewer->akun)->post(route('petugas.tinjauan-kuesioner.store', $booking), [
            'keputusan' => 'KEDALUWARSA', 'alasan_tinjauan' => 'Belum berakhir.',
        ])->assertSessionHasErrors([
            'keputusan' => 'Penutupan karena waktu pelayanan berakhir hanya dapat dilakukan setelah jam selesai.',
        ]);

        $this->travelTo(CarbonImmutable::parse('2026-09-15 10:00:01', 'UTC'));

        $queue = $this->actingAs($reviewer->akun)->get(route('petugas.tinjauan-kuesioner.index'))->assertOk();
        $this->assertCount(0, $queue->viewData('antreanAktif'));
        $this->assertCount(1, $queue->viewData('antreanLewatWaktu'));
        $this->actingAs($reviewer->akun)
            ->get(route('petugas.tinjauan-kuesioner.show', $booking))
            ->assertOk()
            ->assertDontSee('value="DILANJUTKAN"', false)
            ->assertSee('value="KEDALUWARSA"', false);

        $noShowPage = $this->actingAs($petugas->akun)->get(route('petugas.check-in.index'))->assertOk();
        $this->assertCount(0, $noShowPage->viewData('pemesananTidakHadir'));
        $this->actingAs($petugas->akun)
            ->patch(route('petugas.pemesanan.tidak-hadir', $booking))
            ->assertSessionHasErrors([
                'pemesanan' => 'Pemesanan ini masih menunggu tinjauan kuesioner sehingga tidak dapat ditandai Tidak Hadir.',
            ]);
        $this->assertSame('TERJADWAL', $booking->fresh()->status_pemesanan);

        $this->actingAs($reviewer->akun)->post(route('petugas.tinjauan-kuesioner.store', $booking), [
            'keputusan' => 'KEDALUWARSA', 'alasan_tinjauan' => 'Waktu pelayanan berakhir sebelum tinjauan.',
        ])->assertSessionHasNoErrors();

        $this->assertSame('DIHENTIKAN_PRASELEKSI', $booking->fresh()->status_pemesanan);
        $this->assertSame('KEDALUWARSA', $booking->fresh()->kuesionerPradonasi->status_tinjauan);
        $this->assertNull($booking->fresh()->kode_checkin);
        $this->assertDatabaseCount('pemberitahuan', 1);
    }

    public function test_praseleksi_stop_frees_capacity_but_blocks_same_donor_on_same_schedule(): void
    {
        $schedule = $this->schedule('2026-09-16', kapasitas: 1);
        $booking = $this->heldBooking($schedule);
        $otherDonor = $this->booking($this->schedule('2026-10-20'))->pendonor;

        $this->actingAs($otherDonor->akun)
            ->post(route('pendonor.pemesanan.store', $schedule))
            ->assertSessionHasErrors(['pemesanan' => 'Kapasitas jadwal sudah penuh.']);

        $this->actingAs($this->petugas(reviewer: true)->akun)
            ->post(route('petugas.tinjauan-kuesioner.store', $booking), [
                'keputusan' => 'DITOLAK', 'alasan_tinjauan' => 'Penjelasan sintetis.',
            ])->assertSessionHasNoErrors();

        // Slot sudah bebas, sehingga penolakan berikut hanya dapat berasal dari aturan jadwal yang sama.
        $this->actingAs($booking->pendonor->akun)
            ->post(route('pendonor.pemesanan.store', $schedule))
            ->assertSessionHasErrors(['pemesanan' => 'Pendaftaran donor untuk jadwal ini sudah pernah dibuat.']);

        $this->actingAs($otherDonor->akun)
            ->post(route('pendonor.pemesanan.store', $schedule))
            ->assertSessionHasNoErrors();

        $this->actingAs($booking->pendonor->akun)
            ->post(route('pendonor.pemesanan.store', $this->schedule('2026-09-17')))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('penyumbangan', 0);
    }

    public function test_legacy_questionnaire_without_review_status_still_checks_in(): void
    {
        $booking = $this->booking($this->schedule());
        $question = $this->question('JIKA_YA');
        $questionnaire = KuesionerPradonasi::create([
            'id_pemesanan' => $booking->id_pemesanan,
            'waktu_pengisian' => now(),
        ]);
        JawabanKuesioner::create([
            'id_kuesioner' => $questionnaire->id_kuesioner,
            'id_pertanyaan' => $question->id_pertanyaan,
            'jawaban' => 'YA',
        ]);
        $booking->update(['kode_checkin' => 'UDD-ABCDEF000001']);

        $this->assertNull($questionnaire->fresh()->status_tinjauan);
        $this->assertNull(JawabanKuesioner::query()->first()->hasil_evaluasi_pemicu);

        $this->actingAs($this->petugas(reviewer: false)->akun)
            ->post(route('petugas.check-in.store'), ['kode_checkin' => 'UDD-ABCDEF000001'])
            ->assertSessionHas('success', 'Check-in Pendonor berhasil.');
        $this->assertSame('CHECK_IN', $booking->fresh()->status_pemesanan);
    }

    public function test_failure_while_issuing_code_rolls_back_the_review_decision(): void
    {
        $booking = $this->heldBooking();
        $reviewer = $this->petugas(reviewer: true);
        $before = $booking->kuesionerPradonasi->getAttributes();

        PemesananDonor::updating(function (PemesananDonor $item): void {
            if ($item->kode_checkin !== null) {
                throw new RuntimeException('Simulated code failure');
            }
        });
        $this->withoutExceptionHandling();

        try {
            $this->actingAs($reviewer->akun)->post(route('petugas.tinjauan-kuesioner.store', $booking), [
                'keputusan' => 'DILANJUTKAN', 'alasan_tinjauan' => 'Gagal disimulasikan.',
            ]);
            $this->fail('Kegagalan penerbitan kode harus membatalkan keputusan.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated code failure', $exception->getMessage());
        } finally {
            PemesananDonor::flushEventListeners();
        }

        $this->assertEquals($before, $booking->fresh()->kuesionerPradonasi->getAttributes());
        $this->assertNull($booking->fresh()->kode_checkin);
        $this->assertDatabaseCount('pemberitahuan', 0);
    }

    public function test_donor_sees_pending_message_and_seleksi_shows_review_summary(): void
    {
        $booking = $this->heldBooking();
        $this->actingAs($booking->pendonor->akun)
            ->get(route('pendonor.kode-checkin.show', $booking))
            ->assertOk()
            ->assertSee(self::PENDING_MESSAGE);

        $reviewer = $this->petugas(reviewer: true);
        $this->actingAs($reviewer->akun)->post(route('petugas.tinjauan-kuesioner.store', $booking), [
            'keputusan' => 'DILANJUTKAN', 'alasan_tinjauan' => 'Hasil klarifikasi sintetis.',
        ]);
        $petugas = $this->petugas(reviewer: false);
        $this->actingAs($petugas->akun)->post(route('petugas.check-in.store'), [
            'kode_checkin' => $booking->fresh()->kode_checkin,
        ]);

        $this->actingAs($petugas->akun)
            ->get(route('petugas.seleksi.show', $booking))
            ->assertOk()
            ->assertSee('Dilanjutkan setelah tinjauan')
            ->assertSee('Hasil klarifikasi sintetis.')
            ->assertSee($reviewer->nama_petugas);

        PertanyaanKuesioner::query()->update(['status_aktif' => false]);
        $plain = $this->booking($this->schedule());
        $this->submit($plain, [$this->question('TIDAK_MEMICU')->id_pertanyaan => 'YA'])
            ->assertSessionHas('success', 'Kuesioner dan kode check-in berhasil disimpan.');
        $this->actingAs($petugas->akun)->post(route('petugas.check-in.store'), [
            'kode_checkin' => $plain->fresh()->kode_checkin,
        ]);
        $this->actingAs($petugas->akun)
            ->get(route('petugas.kuesioner.show', $plain))
            ->assertOk()
            ->assertSee('Tidak perlu ditinjau')
            ->assertDontSee('Lolos');
    }

    public function test_admin_question_configuration_rules(): void
    {
        $admin = $this->account('ADMIN');
        $base = ['teks_pertanyaan' => 'Pertanyaan admin sintetis', 'kategori' => null, 'urutan' => 50];

        $this->actingAs($admin)->post(route('admin.pertanyaan.store'), $base + [
            'jenis_jawaban' => 'YA_TIDAK', 'status_aktif' => '1', 'konfigurasi_pemicu' => 'BELUM_DIKONFIGURASI',
        ])->assertSessionHasErrors([
            'status_aktif' => 'Pertanyaan aktif harus memiliki konfigurasi pemicu yang sudah ditetapkan.',
        ]);
        $this->actingAs($admin)->post(route('admin.pertanyaan.store'), $base + [
            'jenis_jawaban' => 'TEKS', 'status_aktif' => '1', 'konfigurasi_pemicu' => 'JIKA_YA',
        ])->assertSessionHasErrors([
            'konfigurasi_pemicu' => 'Konfigurasi pemicu tidak sesuai dengan jenis jawaban.',
        ]);
        $this->assertDatabaseCount('pertanyaan_kuesioner', 0);

        $this->actingAs($admin)->post(route('admin.pertanyaan.store'), $base + [
            'jenis_jawaban' => 'YA_TIDAK', 'status_aktif' => '0', 'konfigurasi_pemicu' => 'BELUM_DIKONFIGURASI',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pertanyaan_kuesioner', [
            'teks_pertanyaan' => 'Pertanyaan admin sintetis',
            'konfigurasi_pemicu' => 'BELUM_DIKONFIGURASI',
            'status_aktif' => false,
        ]);
    }

    public function test_admin_cannot_change_meaningful_attributes_of_answered_question(): void
    {
        $admin = $this->account('ADMIN');
        $question = $this->question(null, kategori: 'Dalam waktu 12 bulan terakhir');
        $booking = $this->booking($this->schedule());
        $this->submit($booking, [$question->id_pertanyaan => 'YA']);
        $payload = [
            'teks_pertanyaan' => $question->teks_pertanyaan,
            'kategori' => 'Dalam waktu 12 bulan terakhir',
            'jenis_jawaban' => 'YA_TIDAK',
            'urutan' => $question->urutan,
            'status_aktif' => '1',
            'konfigurasi_pemicu' => 'BELUM_DIKONFIGURASI',
        ];
        $locked = 'Teks, kategori, jenis jawaban, dan aturan tinjauan pertanyaan yang sudah memiliki jawaban tidak dapat diubah. Nonaktifkan pertanyaan ini dan buat pertanyaan baru.';

        foreach ([
            ['teks_pertanyaan' => 'Teks diubah'],
            ['kategori' => 'Tahun 1977 hingga sekarang'],
            ['jenis_jawaban' => 'TEKS', 'konfigurasi_pemicu' => 'TIDAK_MEMICU'],
        ] as $change) {
            $this->actingAs($admin)
                ->put(route('admin.pertanyaan.update', $question), array_merge($payload, $change, ['status_aktif' => '0']))
                ->assertSessionHasErrors(['pertanyaan' => $locked]);
        }

        $this->actingAs($admin)
            ->put(route('admin.pertanyaan.update', $question), array_merge($payload, ['konfigurasi_pemicu' => 'JIKA_YA', 'urutan' => 99]))
            ->assertSessionHasNoErrors();
        $this->assertSame('JIKA_YA', $question->fresh()->konfigurasi_pemicu);
        $this->assertSame(99, (int) $question->fresh()->urutan);

        $this->actingAs($admin)
            ->put(route('admin.pertanyaan.update', $question), array_merge($payload, ['konfigurasi_pemicu' => 'TIDAK_MEMICU']))
            ->assertSessionHasErrors(['pertanyaan' => $locked]);
        $this->actingAs($admin)
            ->put(route('admin.pertanyaan.update', $question), array_merge($payload, ['konfigurasi_pemicu' => 'JIKA_YA', 'status_aktif' => '0']))
            ->assertSessionHasNoErrors();

        $fresh = $question->fresh();
        $this->assertSame('JIKA_YA', $fresh->konfigurasi_pemicu);
        $this->assertSame('Dalam waktu 12 bulan terakhir', $fresh->kategori);
        $this->assertFalse($fresh->status_aktif);
        $this->assertSame(['TIDAK_DAPAT_DIEVALUASI'], $this->snapshot($booking, 'hasil_evaluasi_pemicu'));
    }

    public function test_admin_grants_reviewer_permission_without_changing_other_attributes(): void
    {
        $admin = $this->account('ADMIN');
        $petugas = $this->petugas(reviewer: false);

        $this->actingAs($admin)->put(route('admin.petugas.update', $petugas), [
            'email' => $petugas->akun->email,
            'nama_petugas' => $petugas->nama_petugas,
            'boleh_meninjau_kuesioner' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertTrue($petugas->fresh()->boleh_meninjau_kuesioner);

        $this->actingAs($admin)->put(route('admin.petugas.update', $petugas), [
            'email' => $petugas->akun->email,
            'nama_petugas' => 'Nama Baru',
        ])->assertSessionHasNoErrors();
        $this->assertTrue($petugas->fresh()->boleh_meninjau_kuesioner);

        $this->actingAs($admin)->put(route('admin.petugas.update', $petugas), [
            'email' => $petugas->akun->email,
            'nama_petugas' => 'Nama Baru',
            'boleh_meninjau_kuesioner' => '0',
        ])->assertSessionHasNoErrors();
        $this->assertFalse($petugas->fresh()->boleh_meninjau_kuesioner);
        $this->assertSame('PETUGAS', $petugas->akun->fresh()->peran);
    }

    private function submit(PemesananDonor $booking, array $answers)
    {
        return $this->actingAs($booking->pendonor->akun)
            ->post(route('pendonor.kuesioner.store', $booking), ['persetujuan' => '1', 'answers' => $answers]);
    }

    private function heldBooking(?JadwalPelayanan $schedule = null): PemesananDonor
    {
        $booking = $this->booking($schedule ?? $this->schedule());
        $this->heldQuestion ??= $this->question('JIKA_YA');
        $this->submit($booking, [$this->heldQuestion->id_pertanyaan => 'YA'])
            ->assertSessionHas('success', self::HELD_FLASH);

        $booking->refresh();
        $this->assertSame('MENUNGGU_TINJAUAN', $booking->kuesionerPradonasi->status_tinjauan);

        return $booking;
    }

    private function snapshot(PemesananDonor $booking, string $column): array
    {
        return JawabanKuesioner::query()
            ->join('pertanyaan_kuesioner', 'pertanyaan_kuesioner.id_pertanyaan', '=', 'jawaban_kuesioner.id_pertanyaan')
            ->where('id_kuesioner', $booking->fresh()->kuesionerPradonasi->id_kuesioner)
            ->orderBy('pertanyaan_kuesioner.urutan')
            ->pluck('jawaban_kuesioner.'.$column)
            ->all();
    }

    private function account(string $role, string $status = 'AKTIF'): Akun
    {
        $number = ++$this->sequence;

        return Akun::create([
            'email' => "tinjauan-{$number}@example.test",
            'password_hash' => 'test-hash',
            'peran' => $role,
            'status_akun' => $status,
        ]);
    }

    private function petugas(bool $reviewer, string $status = 'AKTIF'): Petugas
    {
        $account = $this->account('PETUGAS', $status);

        return Petugas::create([
            'id_akun' => $account->id_akun,
            'nomor_petugas' => 'PTG-T'.$account->id_akun,
            'nama_petugas' => 'Petugas Sintetis '.$account->id_akun,
            'boleh_meninjau_kuesioner' => $reviewer,
        ]);
    }

    private function schedule(string $date = '2026-09-15', string $start = '08:00', string $end = '17:00', int $kapasitas = 10): JadwalPelayanan
    {
        return JadwalPelayanan::create([
            'tanggal' => $date,
            'jam_mulai' => $start,
            'jam_selesai' => $end,
            'kapasitas' => $kapasitas,
            'status_jadwal' => 'DIBUKA',
        ]);
    }

    private function booking(JadwalPelayanan $schedule): PemesananDonor
    {
        $account = $this->account('PENDONOR');
        $donor = Pendonor::create([
            'id_akun' => $account->id_akun,
            'id_golongan_darah' => null,
            'nik' => str_pad((string) $account->id_akun, 16, '9', STR_PAD_LEFT),
            'nomor_donor' => null,
            'nama_lengkap' => 'Pendonor Sintetis '.$account->id_akun,
            'jenis_kelamin' => 'LAKI_LAKI',
            'tanggal_lahir' => '1990-01-01',
            'tempat_lahir' => 'Kota Uji',
            'alamat' => 'Alamat sintetis',
            'nomor_telepon' => '0800000'.str_pad((string) $account->id_akun, 5, '0', STR_PAD_LEFT),
        ]);

        return PemesananDonor::create([
            'id_pendonor' => $donor->id_pendonor,
            'id_jadwal' => $schedule->id_jadwal,
            'waktu_pemesanan' => now(),
            'kode_checkin' => null,
            'waktu_checkin' => null,
            'status_pemesanan' => 'TERJADWAL',
        ]);
    }

    private function question(?string $configuration, string $type = 'YA_TIDAK', ?string $kategori = null): PertanyaanKuesioner
    {
        $number = ++$this->sequence;
        $attributes = [
            'teks_pertanyaan' => 'Pertanyaan sintetis '.$number,
            'kategori' => $kategori,
            'jenis_jawaban' => $type,
            'urutan' => $number,
            'status_aktif' => true,
        ];

        if ($configuration !== null) {
            $attributes['konfigurasi_pemicu'] = $configuration;
        }

        return PertanyaanKuesioner::create($attributes);
    }
}
