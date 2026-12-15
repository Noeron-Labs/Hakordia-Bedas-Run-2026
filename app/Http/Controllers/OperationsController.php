<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Audit;
use App\Models\Batch;
use App\Models\Booth;
use App\Models\BoothEntry;
use App\Models\Pickup;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Operations;
use App\Services\ParticipantReport;
use App\Services\RacePackReport;
use Illuminate\Http\Request;
use Inertia\Inertia;

class OperationsController extends Controller
{
    public function dashboard(Request $r, RacePackReport $report)
    {
        $filters = $report->filters($r);

        return Inertia::render('RacePackDashboard', [
            'summary' => fn () => $report->summary($filters),
            'participants' => fn () => $report->participants($filters, $r->user()->id)->paginate(30)->appends($filters)->through(fn ($row) => $report->row($row)),
            'filters' => $filters,
            'batches' => fn () => Batch::orderByDesc('id')->get(['id', 'name']),
            'activities' => fn () => Activity::all(['id', 'name']),
            'staff' => fn () => User::where(fn ($q) => $q->where('active', true)->whereIn('role', ['admin', 'race_pack']))
                ->orWhereIn('id', Pickup::whereNull('revoked_at')->select('user_id'))->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function racePackDetail(Request $r, string $id, RacePackReport $report)
    {
        $filters = $report->filters($r);
        $context = $r->validate(['page' => 'nullable|integer|min:1']);
        $record = $report->participants([], $r->user()->id)->addSelect('p.staff_note as note_cipher')->where('t.id', $id)->first();
        abort_unless($record, 404);
        Audit::create(['user_id' => $r->user()->id, 'action' => 'race_pack.viewed', 'subject' => $id]);
        $query = http_build_query([...$filters, 'page' => $context['page'] ?? null]);

        return Inertia::render('RacePackDetail', ['participant' => $report->row($record, true), 'back_url' => '/petugas/race-pack/dashboard'.($query ? '?'.$query : '')]);
    }

    public function racePack()
    {
        return Inertia::render('RacePack');
    }

    public function manualRacePack(Request $r, string $id, Operations $ops, ParticipantReport $report)
    {
        $ticket = Ticket::where('status', 'valid')->findOrFail($id);
        $context = $r->validate(['page' => 'nullable|integer|min:1']);
        $query = http_build_query([...$report->filters($r), 'page' => $context['page'] ?? null]);

        return Inertia::render('RacePack', [
            'manual' => [
                'preview' => $ops->preview($ticket),
                'confirm_url' => '/admin/peserta/'.$ticket->id.'/ambil-race-pack',
                'back_url' => '/admin/peserta'.($query ? '?'.$query : ''),
            ],
        ]);
    }

    public function scan(Request $r, Operations $ops)
    {
        $data = $r->validate(['token' => 'required|string|size:64']);

        return response()->json($ops->preview($ops->ticket($data['token'])));
    }

    public function collect(Request $r, Operations $ops, ?string $id = null)
    {
        $data = $r->validate(['token' => $id === null ? 'required|string|size:64' : 'prohibited', 'confirmed' => 'required|accepted']);
        $fields = $r->only('collection_method', 'representative_name', 'representative_whatsapp', 'representative_note');

        return response()->json($id === null
            ? $ops->collect($data['token'], $r->user()->id, $fields)
            : $ops->collectTicket($id, $r->user()->id, $fields));
    }

    public function correct(Request $r, Operations $ops, string $id)
    {
        $data = $r->validate(['reason' => 'required|string|min:5|max:1000']);
        $ops->correct($id, $r->user()->id, $data['reason']);

        return response()->json(['message' => 'Koreksi tercatat. Race pack dapat dikonfirmasi kembali.']);
    }

    public function booths()
    {
        return Inertia::render('Booth', ['booths' => Booth::all(['id', 'name'])]);
    }

    public function state(int $id, Operations $ops)
    {
        $b = Booth::findOrFail($id);
        $t = $b->current_ticket_id ? Ticket::find($b->current_ticket_id) : null;

        return response()->json(['current' => $t && $t->status === 'valid' ? $ops->poster($t) : null, 'entries' => BoothEntry::where('booth_id', $id)->whereIn('ticket_id', Ticket::where('status', 'valid')->select('id'))->whereIn('status', ['queued', 'showing', 'done'])->orderByRaw("CASE WHEN status IN ('queued', 'showing') THEN 0 ELSE 1 END")->orderByRaw("CASE WHEN status IN ('queued', 'showing') THEN sequence ELSE -sequence END")->limit(100)->get()->map(function ($e) use ($ops) {
            $t = Ticket::findOrFail($e->ticket_id);

            return [...$e->only('id', 'status'), ...$ops->poster($t), 'id' => $e->id];
        })]);
    }

    public function enqueue(Request $r, int $id, Operations $ops)
    {
        $data = $r->validate(['token' => 'required|string|size:64', 'request_key' => 'required|uuid']);
        $ops->scanBooth($id, $data['token'], $data['request_key'], $r->user()->id);

        return $this->state($id, $ops);
    }

    public function control(Request $r, int $id, Operations $ops)
    {
        $data = $r->validate(['command' => 'required|in:show,next,remove,reset', 'entry' => 'nullable|uuid']);
        $ops->control($id, $data['command'], $data['entry'] ?? null, $r->user()->id);

        return $this->state($id, $ops);
    }

    private function displayBooth(string $token): Booth
    {
        abort_unless(preg_match('/^[a-f0-9]{64}$/D', $token), 404);

        return Booth::where('display_hash', hash('sha256', $token))->firstOrFail();
    }

    public function display(string $token)
    {
        $b = $this->displayBooth($token);

        return Inertia::render('Display', ['token' => $token, 'booth_name' => $b->name]);
    }

    public function displayState(string $token, Operations $ops)
    {
        $b = $this->displayBooth($token);
        $t = $b->current_ticket_id ? Ticket::find($b->current_ticket_id) : null;

        return response()->json(['current' => $t && $t->status === 'valid' ? $ops->poster($t) : null]);
    }
}
