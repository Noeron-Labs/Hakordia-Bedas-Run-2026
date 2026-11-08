<?php

namespace App\Http\Controllers;

use App\Models\Booth;
use App\Models\BoothEntry;
use App\Models\Ticket;
use App\Services\Operations;
use Illuminate\Http\Request;
use Inertia\Inertia;

class OperationsController extends Controller
{
    public function racePack()
    {
        return Inertia::render('RacePack');
    }

    public function scan(Request $r, Operations $ops)
    {
        $data = $r->validate(['token' => 'required|string|size:64']);

        return response()->json($ops->preview($ops->ticket($data['token'])));
    }

    public function collect(Request $r, Operations $ops)
    {
        $data = $r->validate(['token' => 'required|string|size:64', 'confirmed' => 'required|accepted']);

        return response()->json($ops->collect($data['token'], $r->user()->id, $r->only('collection_method', 'representative_name', 'representative_whatsapp', 'representative_note')));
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
