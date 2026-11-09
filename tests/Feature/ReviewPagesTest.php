<?php

namespace Tests\Feature;

use App\Http\Middleware\InertiaMiddleware;
use App\Models\Audit;
use App\Models\Institution;
use App\Models\User;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EventFixture;
use Tests\TestCase;

class ReviewPagesTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    public function test_institution_sort_applies_before_pagination_and_keeps_stable_order_and_private_list(): void
    {
        [$zulu, $batch] = $this->fixture();
        $zulu->update(['name' => 'Zulu Sintetis']);
        [, , $grant, $allocations] = $this->invitationFixture($batch, $zulu, 50);
        $allocations[0]->update(['quota' => 40]);
        $alpha = Institution::create(['name' => 'alpha Sintetis']);
        [, , $alphaGrant] = $this->invitationFixture($batch, $alpha);
        $s = app(Registration::class);
        $ids = [];
        for ($n = 1; $n <= 26; $n++) {
            $hold = $s->reserve($this->input($n === 26 ? $alpha : $zulu, $allocations[0], $n), 'owner'.$n, $n === 26 ? $alphaGrant : $grant);
            $ids[] = $s->submit($hold->id, 'owner'.$n, [...$this->answers(), 'name' => 'Peserta Sintetis '.$n])->id;
        }
        DB::table('submissions')->update(['created_at' => '2026-11-01 00:00:00+00']);
        $alphaId = array_pop($ids);
        sort($ids);
        $this->actingAs($this->admin())->get('/admin/validasi?sort=institution_asc')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->has('submissions.data', 25)->where('submissions.total', 26)->where('submissions.data.0.id', $alphaId)->where('submissions.data.1.id', $ids[0])
            ->missing('submissions.data.0.private_data')->missing('submissions.data.0.nik')->missing('submissions.data.0.answers'));
        $this->get('/admin/validasi?sort=institution_asc&page=2')->assertInertia(fn (Assert $p) => $p->has('submissions.data', 1)->where('submissions.data.0.id', $ids[24]));
        $this->get('/admin/validasi?sort=institution_desc')->assertInertia(fn (Assert $p) => $p->where('submissions.data.0.id', $ids[0]));
        $alpha->update(['name' => 'Master diganti', 'active' => false]);
        $this->get('/admin/validasi?institution='.$alpha->id)->assertInertia(fn (Assert $p) => $p->where('submissions.total', 1)->where('submissions.data.0.institution_name', 'alpha Sintetis')->where('selected_institution.name', 'Master diganti')->where('selected_institution.active', false));
        $this->get('/admin/validasi?institution=public')->assertInertia(fn (Assert $p) => $p->where('submissions.total', 0));
    }

    public function test_detail_page_contains_ordered_pair_inputs_and_keeps_safe_filter_context(): void
    {
        [$i, $batch] = $this->fixture();
        [, , $grant, $allocations] = $this->invitationFixture($batch, $i);
        $s = app(Registration::class);
        $input = [...$this->input($i, $allocations[1]), ...$this->answers(), 'is_disabled' => true, 'has_companion' => true, 'medical_history' => 'Catatan kesehatan <sintetis>', 'companion' => [...$this->answers(), 'nik' => '0000000000000002', 'name' => 'Pendamping Sintetis', 'whatsapp' => '081234567892']];
        $submission = $s->submitInvitation($input, 'owner', $grant);
        $submission->update(['private_data' => [...$submission->private_data, 'turnstile_token' => 'Rahasia sintetis yang tidak boleh dikirim']]);
        $filters = ['q' => 'Sintetis', 'status' => 'pending', 'lane' => 'internal', 'allocation' => $allocations[1]->id, 'institution' => $i->id, 'sort' => 'institution_desc', 'page' => 3];
        $query = http_build_query($filters);
        $this->actingAs($this->admin())->get('/admin/detail-validasi/'.$submission->id.'?'.$query.'&return_to=https://example.test')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn (Assert $p) => $p->component('ReviewDetail')->has('submission.members', 2)->missing('submission.answers')
                ->where('submission.members.0.answers.nik', $input['nik'])->where('submission.members.1.answers.nik', $input['companion']['nik'])
                ->where('submission.members.0.answers.batch', $batch->name)->where('submission.members.0.answers.activity', 'Inclusive Walk 2K')->where('submission.members.0.answers.institution_name', $i->name)
                ->where('submission.members.0.answers.is_disabled', true)->where('submission.members.0.answers.has_companion', true)
                ->where('submission.members.0.answers.medical_history', 'Catatan kesehatan <sintetis>')->where('submission.members.1.answers.whatsapp', '081234567892')
                ->missing('submission.members.0.answers.turnstile_token')->missing('submission.members.0.private_data')->missing('submission.members.0.identity_id')
                ->where('back_url', '/admin/validasi?'.$query)->where('decision_url', '/admin/validasi/'.$submission->id.'?'.$query));
        $this->assertDatabaseHas('audits', ['action' => 'submission.viewed', 'subject' => $submission->id]);
        $this->post('/admin/validasi/'.$submission->id.'?'.$query, ['decision' => 'valid'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('tickets', 2);
        $this->post('/admin/validasi/'.$submission->id.'?'.$query, ['decision' => 'valid'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('tickets', 2);
        $this->assertSame(2, Audit::where('action', 'submission.approved')->count());
        $this->get('/admin/detail-validasi/'.$submission->id)->assertInertia(fn (Assert $p) => $p->where('submission.status', 'valid'));
    }

    public function test_decisions_keep_filter_and_sort_and_move_to_last_existing_page(): void
    {
        [$i, , $a] = $this->fixture(40);
        $s = app(Registration::class);
        for ($n = 1; $n <= 26; $n++) {
            $last = $s->submit($s->reserve($this->input($i, $a, $n), 'owner'.$n)->id, 'owner'.$n, $this->answers());
        }
        $query = 'status=pending&institution=public&sort=oldest&page=2';
        $this->actingAs($this->admin())->post('/admin/validasi/'.$last->id.'?'.$query, ['decision' => 'valid'])->assertRedirect('/admin/validasi?status=pending&institution=public&sort=oldest&page=1');
        $this->assertDatabaseCount('tickets', 1);
        $this->get('/admin/validasi?institution=public')->assertInertia(fn (Assert $p) => $p->where('submissions.total', 25)->where('submissions.current_page', 1));
        $this->get('/admin/validasi?institution=public&status=valid')->assertInertia(fn (Assert $p) => $p->where('submissions.total', 1)->where('submissions.data.0.id', $last->id));
        $this->post('/admin/validasi/'.$last->id.'?'.$query, ['decision' => 'valid'])->assertSessionHasNoErrors();
        $this->assertSame(1, Audit::where('action', 'submission.approved')->count());
    }

    public function test_partial_reload_skips_allocation_options_and_invalid_context_never_commits_decision(): void
    {
        [$i, , $a] = $this->fixture();
        $s = app(Registration::class);
        $sub = $s->submit($s->reserve($this->input($i, $a), 'owner')->id, 'owner', $this->answers());
        $this->actingAs($this->admin());
        $sql = [];
        DB::listen(function ($event) use (&$sql) {
            $sql[] = $event->sql;
        });
        $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => app(InertiaMiddleware::class)->version(Request::create('/admin/validasi')), 'X-Inertia-Partial-Component' => 'ReviewSubmissions', 'X-Inertia-Partial-Data' => 'submissions,filters,selected_institution'])
            ->get('/admin/validasi?institution=public&sort=institution_asc')->assertOk()->assertJsonMissingPath('props.allocations')->assertJsonPath('props.submissions.total', 1);
        $this->assertFalse(collect($sql)->contains(fn ($q) => str_contains($q, 'from "allocations" inner join "batches"')));
        $this->flushHeaders();
        foreach (['sort=bad', 'institution=9999999', 'lane=bad', 'page=0'] as $query) {
            $this->postJson('/admin/validasi/'.$sub->id.'?'.$query, ['decision' => 'valid'])->assertUnprocessable();
        }
        $this->assertSame('pending', $sub->fresh()->status);
        $this->assertDatabaseCount('tickets', 0);
        $this->post('/admin/validasi/'.$sub->id.'?status=pending&sort=institution_asc', ['decision' => 'rejected', 'reason' => ''])->assertSessionHasErrors('reason');
        $this->post('/admin/validasi/'.$sub->id.'?status=pending&sort=institution_asc', ['decision' => 'rejected', 'reason' => 'Alasan sintetis'])->assertRedirect('/admin/validasi?status=pending&sort=institution_asc&page=1');
        $this->get('/admin/detail-validasi/'.$sub->id)->assertInertia(fn (Assert $p) => $p->where('submission.status', 'rejected')->where('submission.rejection_reason', 'Alasan sintetis'));
        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_new_detail_route_requires_active_admin_and_uuid(): void
    {
        [$i, , $a] = $this->fixture();
        $s = app(Registration::class);
        $sub = $s->submit($s->reserve($this->input($i, $a), 'owner')->id, 'owner', $this->answers());
        $url = '/admin/detail-validasi/'.$sub->id;
        $this->get($url)->assertRedirect('/masuk');
        foreach (['race_pack', 'booth'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'active' => true]))->get($url)->assertForbidden();
        }
        $this->actingAs(User::factory()->create(['role' => 'admin', 'active' => false]))->get($url)->assertForbidden();
        $this->actingAs($this->admin())->get('/admin/detail-validasi/not-a-uuid')->assertNotFound();
        $this->get('/admin/detail-validasi/'.Str::uuid())->assertNotFound();
        $this->get($url)->assertInertia(fn (Assert $p) => $p->has('submission.members', 1)->where('submission.members.0.role', 'Peserta utama'));
    }
}
