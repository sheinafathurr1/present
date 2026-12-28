<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\SchedulerHeartbeat;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchedulerHeartbeatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 12, 28)->setTime(9, 1)); // Senin
        $this->setUpSchool();
    }

    public function test_schedule_run_records_a_heartbeat(): void
    {
        $this->assertNull(SchedulerHeartbeat::lastRun());
        $this->assertFalse(SchedulerHeartbeat::healthy());

        $this->artisan('schedule:run')->assertSuccessful();

        $this->assertSame('2026-12-28 09:01', SchedulerHeartbeat::lastRun()->format('Y-m-d H:i'));
        $this->assertTrue(SchedulerHeartbeat::healthy());

        $this->travelTo(now()->addMinutes(11));
        $this->assertFalse(SchedulerHeartbeat::healthy(), 'Lebih dari 10 menit tanpa detak: cron dianggap berhenti');
    }

    public function test_admin_is_warned_when_cron_does_not_run(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/dashboard')->assertOk()
            ->assertSee('Penjadwal otomatis (cron) belum pernah berjalan.', false);
        $this->get('/pengaturan')->assertOk()->assertSee('belum pernah berjalan');

        SchedulerHeartbeat::beat();
        $this->get('/dashboard')->assertDontSee('Penjadwal otomatis (cron)');
        $this->get('/pengaturan')->assertSee('Penjadwal otomatis berjalan');

        $this->travelTo(now()->addHours(3));
        $this->get('/dashboard')->assertSee('Penjadwal otomatis (cron) berhenti berjalan.', false)
            ->assertSee('Terakhir berjalan 3 jam yang lalu');

        // Pimpinan tidak bisa memperbaiki cron, jadi tidak diganggu peringatannya.
        $this->actingAs(User::factory()->pimpinan()->create())->get('/dashboard')->assertDontSee('Penjadwal otomatis (cron)');
    }

    public function test_absent_marking_lock_expires_quickly(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, 'presensi:tandai-alpa'));

        $this->assertTrue($event->withoutOverlapping);
        $this->assertSame(10, $event->expiresAt);
    }
}
