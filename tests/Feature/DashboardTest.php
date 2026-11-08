<?php

namespace Tests\Feature;

use App\Models\Audit;
use App\Models\EventSetting;
use App\Models\Reservation;
use App\Services\Operations;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EventFixture;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    public function test_summary_counts_valid_jerseys_retains_old_sizes_and_excludes_pending_rejected_and_expired_holds(): void
    {
        [$institution, , $allocation] = $this->fixture(10);
        EventSetting::findOrFail(1)->update(['jersey_sizes' => ['S', 'M', 'L', 'XL']]);
        $service = app(Registration::class);
        $tickets = [];
        foreach (['M', 'S', 'XL', 'M'] as $index => $size) {
            $hold = $service->reserve($this->input($institution, $allocation, $index + 1), 'owner-'.$index);
            $tickets[] = $this->issue($service, $hold->id, 'owner-'.$index, [...$this->answers(), 'jersey_size' => $size]);
        }
        $tickets[3]->update(['status' => 'cancelled']);
        EventSetting::findOrFail(1)->update(['jersey_sizes' => ['S', 'M', 'L']]);
        foreach ([5, 6] as $number) {
            $hold = $service->reserve($this->input($institution, $allocation, $number), 'owner-'.$number);
            $submission = $service->submit($hold->id, 'owner-'.$number, [...$this->answers(), 'jersey_size' => 'L']);
            if ($number === 6) {
                $service->reject($submission->id, $this->reviewer(), 'Ditolak untuk pengujian sintetis.');
            }
        }
        $service->reserve($this->input($institution, $allocation, 7), 'active');
        $expired = $service->reserve($this->input($institution, $allocation, 8), 'expired');
        Reservation::findOrFail($expired->id)->update(['expires_at' => Registration::time()->subMinute()]);
        $operations = app(Operations::class);
        foreach ([$tickets[0], $tickets[1]] as $ticket) {
            $operations->collect($ticket->qr_token, $this->reviewer()->id);
        }
        $operations->correct($tickets[1]->id, $this->reviewer()->id, 'Koreksi sintetis');

        $this->actingAs($this->reviewer())->get('/panel')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin')->missing('audits')->where('users', [])->where('booths', [])
            ->where('summary.valid_tickets', 3)->where('summary.tickets', 3)->where('summary.pending', 1)->where('summary.held', 1)
            ->where('summary.picked_up', 1)->where('summary.allocated', 10)->where('allocations.0.available', 5)
            ->where('summary.jerseys', [['size' => 'S', 'count' => 1], ['size' => 'M', 'count' => 1], ['size' => 'L', 'count' => 0], ['size' => 'XL', 'count' => 1]])
            ->missing('summary.private_data')->missing('summary.qr_token')->has('summary.updated_at'));
    }

    public function test_empty_summary_has_zero_counts_and_configured_sizes(): void
    {
        EventSetting::findOrFail(1)->update(['jersey_sizes' => ['S', 'M']]);
        $this->actingAs($this->admin())->get('/panel')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('summary.valid_tickets', 0)->where('summary.picked_up', 0)->where('summary.pending', 0)
            ->where('summary.jerseys', [['size' => 'S', 'count' => 0], ['size' => 'M', 'count' => 0]]));
    }

    public function test_system_logs_are_paginated_newest_first_without_private_audit_payloads(): void
    {
        $admin = $this->admin();
        $existing = Audit::count();
        foreach (range(1, 51) as $number) {
            Audit::create(['user_id' => $admin->id, 'action' => 'race_pack.collected', 'subject' => 'sintetis-'.$number, 'private_data' => ['note' => 'Rahasia sintetis']]);
        }
        Audit::create(['action' => 'system.test', 'subject' => 'Otomatis']);
        $this->actingAs($admin)->get('/admin/log-sistem')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('SystemLogs')->where('logs.total', 52 + $existing)->has('logs.data', 50)->where('logs.data.0.subject', 'Otomatis')
            ->where('logs.data.0.actor', null)->where('logs.data.1.subject', 'sintetis-51')->where('logs.data.1.actor', $admin->name)
            ->missing('logs.data.1.private_data')->missing('logs.data.1.email')->missing('users')->missing('summary')->missing('booths'));
        $this->get('/admin/log-sistem?page=2')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('logs.data', 2 + $existing)->where('logs.data.0.subject', 'sintetis-2')->where('logs.data.1.subject', 'sintetis-1'));
        $admin->update(['active' => false]);
        $this->get('/admin/log-sistem')->assertForbidden();
    }
}
