<?php

namespace App\Http\Controllers;

use App\Models\Allocation;
use App\Models\Audit;
use App\Models\Batch;
use App\Models\Institution;
use App\Models\Invitation;
use App\Models\Reservation;
use App\Models\Submission;
use App\Services\BibNumbers;
use App\Services\ParticipantName;
use App\Services\Registration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BibController extends Controller
{
    public function prefixes(Request $r, Registration $registration)
    {
        $data = $r->validate(['public' => ['required', 'string', 'regex:/^[0-9]{1,8}$/'], 'internal' => ['required', 'string', 'regex:/^[0-9]{1,8}$/', 'different:public'], 'inclusive' => ['required', 'string', 'regex:/^[0-9]{1,8}$/', 'different:public', 'different:internal']]);
        $registration->locked(function () use ($data, $r) {
            $admin = $r->user()->fresh();
            abort_unless($admin?->active && $admin->role === 'admin', 403);
            foreach ($data as $lane => $prefix) {
                $old = DB::table('bib_series')->where('lane', $lane)->value('prefix');
                if ($prefix !== $old && (DB::table('bib_numbers')->where('lane', $lane)->exists() || Reservation::where('bib_lane', $lane)->exists())) {
                    Registration::fail('Prefix jalur yang sudah dipakai pesanan BIB atau reservasi tidak dapat diubah.');
                }
            }
            // Prefix sementara unik memungkinkan pertukaran seri yang belum dipakai.
            foreach (array_keys($data) as $lane) {
                DB::table('bib_series')->where('lane', $lane)->update(['prefix' => ['public' => '_p', 'internal' => '_i', 'inclusive' => '_a'][$lane]]);
            }
            foreach ($data as $lane => $prefix) {
                DB::table('bib_series')->where('lane', $lane)->update(['prefix' => $prefix]);
            }
            Audit::create(['user_id' => $r->user()->id, 'action' => 'bib.prefixes.updated', 'subject' => 'public,internal,inclusive']);
        });

        return redirect('/admin/instansi')->with('message', 'Prefix BIB disimpan.');
    }

    public function draft(Request $request, int $id)
    {
        $draft = Invitation::whereNotNull('draft_data')->findOrFail($id);
        Audit::create(['user_id' => $request->user()->id, 'action' => 'invitation.draft.viewed', 'subject' => (string) $id]);

        return response()->json(['data' => [...$draft->only('name', 'batch_id', 'institution_id', 'institution_name'), 'name_initial_confirmed' => (bool) ($draft->draft_data['name_initial_confirmed'] ?? false)], 'number' => DB::table('bib_numbers')->where('invitation_id', $id)->value('number')]);
    }

    public function saveDraft(Request $r, Registration $registration, BibNumbers $bibs, ?int $id = null)
    {
        $data = $r->validate([
            'batch_id' => 'required|integer|exists:batches,id',
            'name' => 'required|string|max:150', 'name_initial_confirmed' => 'sometimes|boolean',
            'institution_name' => 'nullable|string|max:150',
            'institution_id' => 'nullable|integer|min:1',
            'number' => 'nullable|integer|min:1|max:9999',
            ...array_fill_keys(['nik', 'whatsapp', 'allocation_id', 'expires_at', 'birth_date', 'emergency_contact', 'address', 'jersey_size', 'blood_type', 'medical_history', 'gender', 'province_id', 'regency_id', 'district_id', 'village_id'], 'prohibited'),
        ]);
        ParticipantName::validate($data);
        $registration->locked(function ($settings, $now) use ($r, $id, $data, $bibs) {
            Reservation::where('status', 'held')->where('expires_at', '<=', $now)->update(['status' => 'expired']);
            $bibs->releaseExpired();
            $admin = $r->user()->fresh();
            abort_unless($admin?->active && $admin->role === 'admin', 403);
            $batch = Batch::findOrFail($data['batch_id']);
            if ($batch->lane === 'public' || ! Allocation::where('batch_id', $batch->id)->where('lane', 'internal')->exists()) {
                Registration::fail('Pilih batch yang memiliki alokasi Undangan.');
            }
            if ($batch->closes_at <= $now) {
                Registration::fail('Batch Undangan sudah berakhir. Pilih batch yang masih berlaku.');
            }
            $draft = $id ? Invitation::whereNotNull('draft_data')->findOrFail($id) : new Invitation;
            if ($id && (Submission::whereIn('reservation_id', Reservation::where('invitation_id', $id)->select('id'))->exists() || Reservation::where('invitation_id', $id)->where(fn ($q) => $q->where('status', 'converted')->orWhere(fn ($q) => $q->where('status', 'held')->where('expires_at', '>', $now)))->exists())) {
                Registration::fail('Draf dengan reservasi aktif, pengajuan, atau tiket dikunci.');
            }
            $data = [...$data, ...Institution::target($data, $id ? $draft : null, true)];
            // Draf lama mempertahankan NIK/data terenkripsi dan kategori asal sampai direvisi ke batch lain.
            $answers = [...($draft->draft_data ?? []), ...collect($data)->only(['name', 'name_initial_confirmed', 'institution_id', 'institution_name'])->all()];
            $allocation = $draft->batch_id === $batch->id ? $draft->allocation_id : null;
            $draft->fill(['name' => $data['name'], 'batch_id' => $batch->id, 'allocation_id' => $allocation, 'institution_id' => $data['institution_id'], 'institution_name' => $data['institution_name'], 'max_uses' => 1, 'expires_at' => $batch->closes_at, 'active' => true, 'draft_data' => $answers]);
            // Revisi mencabut tautan lama agar data penerima baru tidak terbuka lewat tautan sebelumnya.
            $token = bin2hex(random_bytes(32));
            $draft->token_hash = hash('sha256', $token);
            $draft->token = $token;
            $draft->save();
            DB::table('bib_numbers')->where('invitation_id', $draft->id)->delete();
            if (! empty($data['number'])) {
                $bibs->book($draft, (int) $data['number']);
            }
            Audit::create(['user_id' => $r->user()->id, 'action' => 'invitation.draft.saved', 'subject' => (string) $draft->id]);
        });

        return redirect('/admin/undangan-peserta')->with('message', 'Draf disimpan. Salin tautan terbaru untuk pemeriksaan dan persetujuan peserta; tautan sebelum revisi sudah dicabut.');
    }

    public function cancelDraft(Request $r, Registration $registration, BibNumbers $bibs, int $id)
    {
        $registration->locked(function ($settings, $now) use ($r, $id) {
            $admin = $r->user()->fresh();
            abort_unless($admin?->active && $admin->role === 'admin', 403);
            $draft = Invitation::whereNotNull('draft_data')->findOrFail($id);
            if (Reservation::where('invitation_id', $id)->where(fn ($q) => $q->whereIn('status', ['converted', 'submitted'])->orWhere(fn ($q) => $q->where('status', 'held')->where('expires_at', '>', $now)))->exists()) {
                Registration::fail('Draf masih memiliki reservasi aktif atau tiket; nomor tidak dapat dilepas.');
            }
            $draft->update(['active' => false]);
            DB::table('bib_numbers')->where('invitation_id', $id)->delete();
            Audit::create(['user_id' => $r->user()->id, 'action' => 'invitation.draft.cancelled', 'subject' => (string) $id]);
        });

        return redirect('/admin/undangan-peserta')->with('message', 'Draf dinonaktifkan dan pesanan BIB yang belum terbit dilepas.');
    }
}
