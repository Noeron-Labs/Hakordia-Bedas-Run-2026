<?php

namespace App\Http\Controllers;

use App\Models\Audit;
use App\Models\Batch;
use App\Models\Institution;
use App\Models\Invitation;
use App\Models\Reservation;
use App\Services\Registration;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class InvitationController extends Controller
{
    public function enter(Request $request, string $token)
    {
        $invitation = Invitation::where('token_hash', hash('sha256', $token))->first();
        $request->session()->forget('invitation_grant');
        if ($invitation) {
            $request->session()->put('invitation_grant', ['id' => $invitation->id, 'token_hash' => $invitation->token_hash]);
        }

        return redirect('/daftar-undangan');
    }

    public function save(Request $request, Registration $service, ?int $id = null)
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'batch_id' => 'required|integer|exists:batches,id',
            'institution_name' => 'nullable|string|max:150',
            'institution_id' => 'nullable|integer|min:1',
            'max_uses' => 'required|integer|min:1|max:100000',
            'expires_at' => 'required|date',
            'active' => 'required|boolean',
        ]);
        $data['institution_name'] = trim($data['institution_name'] ?? '') ?: null;
        $data['expires_at'] = CarbonImmutable::parse($data['expires_at'], 'Asia/Jakarta')->utc();
        $token = $id === null ? bin2hex(random_bytes(32)) : null;
        $service->locked(function ($settings, $now) use ($request, $id, $data, $token) {
            $batch = Batch::findOrFail($data['batch_id']);
            if ($batch->lane === 'public') {
                Registration::fail('Pilih batch Undangan.');
            }
            $invitation = $id === null ? new Invitation : Invitation::whereNull('draft_data')->findOrFail($id);
            $data = [...$data, ...Institution::target($data, $id ? $invitation : null, false)];
            if ($data['active'] && $data['expires_at'] <= $now) {
                Registration::fail('Masa berlaku Undangan aktif harus berada di masa mendatang.');
            }
            if ($id !== null) {
                $counts = $invitation->counts($now);
                if ($data['max_uses'] < $counts['issued'] + $counts['held'] + $counts['pending']) {
                    Registration::fail('Batas Undangan tidak boleh lebih kecil dari tiket terbit ditambah reservasi aktif.');
                }
                if (Reservation::where('invitation_id', $id)->exists() && ((int) $data['batch_id'] !== $invitation->batch_id || ($data['institution_name'] !== $invitation->institution_name || $data['institution_id'] !== $invitation->institution_id))) {
                    Registration::fail('Batch dan instansi Undangan yang sudah dipakai tidak dapat diubah. Buat Undangan baru.');
                }
            } else {
                $invitation->token_hash = hash('sha256', $token);
                $invitation->token = $token;
            }
            $invitation->fill($data)->save();
            Audit::create(['user_id' => $request->user()->id, 'action' => 'invitation.saved', 'subject' => (string) $invitation->id]);

            return $invitation;
        });

        return redirect('/admin/undangan-internal')->with('message', 'Undangan disimpan.')->with('invitation_url', $token ? url('/undangan/'.$token) : null);
    }

    public function rotate(Request $request, Registration $service, int $id)
    {
        $token = bin2hex(random_bytes(32));
        $service->locked(function () use ($request, $id, $token) {
            Invitation::findOrFail($id)->update(['token_hash' => hash('sha256', $token), 'token' => $token]);
            Audit::create(['user_id' => $request->user()->id, 'action' => 'invitation.rotated', 'subject' => (string) $id]);
        });

        return redirect('/admin/undangan-internal')->with('message', 'Tautan diganti. Tautan lama tidak berlaku untuk reservasi baru.')->with('invitation_url', url('/undangan/'.$token));
    }

    public function link(int $id)
    {
        $invitation = Invitation::findOrFail($id);
        $token = $invitation->token;
        abort_unless($token && hash_equals($invitation->token_hash, hash('sha256', $token)), 409, 'Tautan lama belum tersimpan. Gunakan Ganti Tautan sekali agar dapat disalin kembali.');

        return response()->json(['url' => url('/undangan/'.$token)]);
    }
}
