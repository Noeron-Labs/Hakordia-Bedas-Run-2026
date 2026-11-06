<?php

namespace App\Http\Controllers;

use App\Models\Audit;
use App\Models\EventSetting;
use App\Models\Institution;
use App\Models\Invitation;
use App\Models\Reservation;
use App\Models\Submission;
use App\Models\Ticket;
use App\Models\User;
use App\Services\InstitutionImport;
use App\Services\Registration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class InstitutionController extends Controller
{
    public function options(Request $request, Registration $registration)
    {
        $invitation = $registration->invitation($request->session()->get('invitation_grant'));
        abort_unless(($request->user()?->active && $request->user()?->role === 'admin') || ($invitation?->active && $invitation->expires_at > Registration::time()), 403);
        $data = $request->validate(['q' => 'nullable|string|max:150', 'page' => 'nullable|integer|min:1|max:100000']);
        $query = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], Institution::cleanName($data['q'] ?? ''));
        $page = Institution::where('active', true)->whereNotNull('name_key')->when($query !== '', fn ($q) => $q->where('name', 'ilike', '%'.$query.'%'))->orderBy('name')->orderBy('id')->simplePaginate(20, ['id', 'name']);

        return response()->json(['options' => $page->items(), 'has_more' => $page->hasMorePages()]);
    }

    public function reportOptions(Request $request)
    {
        $data = $request->validate(['q' => 'nullable|string|max:150', 'page' => 'nullable|integer|min:1|max:100000']);
        $query = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], Institution::cleanName($data['q'] ?? ''));
        $used = Reservation::where(fn ($q) => $q->whereIn('id', Ticket::select('reservation_id'))->orWhereIn('id', Submission::select('reservation_id')))->select('institution_id');
        $master = Institution::where(fn ($q) => $q->where('active', true)->orWhereIn('id', $used))->selectRaw('id::text AS id, name, active');
        // Peserta Umum memakai instansi tetap tanpa foreign key master.
        $public = DB::query()->selectRaw("'public' AS id, 'Umum/Perorangan' AS name, TRUE AS active");
        $page = DB::query()->fromSub($master->unionAll($public), 'options')
            ->when($query !== '', fn ($q) => $q->where('name', 'ilike', '%'.$query.'%'))->orderBy('name')->orderBy('id')->simplePaginate(20);

        return response()->json(['options' => $page->items(), 'has_more' => $page->hasMorePages()]);
    }

    public function index(Request $request, InstitutionImport $imports)
    {
        $data = $request->validate(['q' => 'nullable|string|max:150', 'preview_page' => 'nullable|integer|min:1|max:100', 'page' => 'nullable|integer|min:1|max:100000']);
        $preview = $imports->read($request->session()->get('institution_preview'), $request->user()->id);
        if ($preview) {
            $preview['total'] = count($preview['rows']);
            $preview['page'] = (int) ($data['preview_page'] ?? 1);
            $preview['rows'] = array_slice($preview['rows'], ($preview['page'] - 1) * 50, 50);
            $previous = Audit::where('action', 'institutions.imported')->where('subject', $preview['id'])->where('user_id', $request->user()->id)->first();
            $preview['result'] = $previous ? json_decode($previous->reason, true) : null;
            unset($preview['user']);
        }

        return Inertia::render('Institutions', ['institutions' => fn () => Institution::when($data['q'] ?? null, fn ($q, $value) => $q->where('name', 'ilike', '%'.$value.'%'))->orderBy('name')->paginate(25, ['id', 'name', 'active'])->withQueryString(), 'filters' => $data, 'preview' => $preview]);
    }

    public function save(Request $request, Registration $registration, ?int $id = null)
    {
        $data = $request->validate(['name' => 'required|string|max:150', 'active' => 'required|boolean']);
        $data['name'] = Institution::cleanName($data['name']);
        if ($data['name'] === '' || preg_match('/[\x00-\x1F\x7F]/u', $data['name'])) {
            throw ValidationException::withMessages(['name' => 'Isi nama instansi yang valid.']);
        }
        $registration->locked(function () use ($data, $id, $request) {
            abort_unless(User::whereKey($request->user()->id)->where('active', true)->where('role', 'admin')->exists(), 403);
            if (Institution::where('name_key', Institution::nameKey($data['name']))->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
                throw ValidationException::withMessages(['name' => 'Nama instansi sudah ada.']);
            }
            $institution = $id ? Institution::findOrFail($id) : new Institution;
            $institution->fill($data)->save();
            Audit::create(['user_id' => $request->user()->id, 'action' => 'institution.saved', 'subject' => (string) $institution->id]);
        });

        return redirect('/admin/master-instansi')->with('message', 'Instansi disimpan.');
    }

    public function delete(Request $request, Registration $registration, int $id)
    {
        $registration->locked(function () use ($request, $id) {
            abort_unless(User::whereKey($request->user()->id)->where('active', true)->where('role', 'admin')->exists(), 403);
            $institution = Institution::findOrFail($id);
            if ($institution->last_bib > 0 || EventSetting::where('public_institution_id', $id)->exists() || Reservation::where('institution_id', $id)->exists() || Invitation::where('institution_id', $id)->exists() || Ticket::where('institution_id', $id)->exists()) {
                Registration::fail('Instansi sudah digunakan. Nonaktifkan agar riwayat tetap tersedia.');
            }
            $institution->delete();
            Audit::create(['user_id' => $request->user()->id, 'action' => 'institution.deleted', 'subject' => (string) $id]);
        });

        return redirect('/admin/master-instansi')->with('message', 'Instansi dihapus.');
    }

    public function template()
    {
        return response()->streamDownload(function () {
            $book = new Spreadsheet;
            $sheet = $book->getActiveSheet()->setTitle('Instansi');
            $sheet->setCellValueExplicit('A1', 'nama_instansi', DataType::TYPE_STRING);
            $sheet->getColumnDimension('A')->setWidth(60);
            $sheet->getStyle('A1')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
            $sheet->getStyle('A1')->getFill()->setFillType('solid')->getStartColor()->setRGB('196B35');
            $sheet->freezePane('A2');
            (new Xlsx($book))->save('php://output');
            $book->disconnectWorksheets();
        }, 'template-instansi.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function preview(Request $request, InstitutionImport $imports)
    {
        $request->validate(['file' => 'required|file|mimes:xlsx|extensions:xlsx|max:5120']);
        $preview = $imports->preview($request->file('file'), $request->user()->id);
        if ($old = $request->session()->get('institution_preview')) {
            if (Str::isUuid($old)) {
                Storage::disk('local')->delete('institution-imports/'.$old.'.json');
            }
        }
        $request->session()->put('institution_preview', $preview['id']);

        return redirect('/admin/master-instansi');
    }

    public function commit(Request $request, InstitutionImport $imports)
    {
        $request->validate(['preview_id' => 'required|uuid']);
        $id = $request->session()->get('institution_preview');
        $preview = $imports->read($id, $request->user()->id);
        if (! $preview || $id !== $request->input('preview_id')) {
            throw ValidationException::withMessages(['file' => 'Pratinjau berubah atau kedaluwarsa. Unggah ulang dan periksa file.']);
        }
        $result = $imports->commit($preview, $request->user()->id);

        return redirect('/admin/master-instansi')->with('message', 'Impor selesai: '.$result['inserted'].' instansi baru, '.$result['skipped'].' dilewati.');
    }

    public function cancelPreview(Request $request, InstitutionImport $imports)
    {
        $data = $request->validate(['preview_id' => 'required|uuid']);
        $id = $data['preview_id'];
        $cancelled = Audit::where('action', 'institutions.import_cancelled')->where('subject', $id)->where('user_id', $request->user()->id)->exists();
        if (! $cancelled && $request->session()->get('institution_preview') !== $id) {
            throw ValidationException::withMessages(['file' => 'Pratinjau berubah atau tidak tersedia pada sesi ini. Muat ulang dan periksa kembali.']);
        }
        $imports->cancel($id, $request->user()->id);
        if ($request->session()->get('institution_preview') === $id) {
            $request->session()->forget('institution_preview');
        }

        return redirect('/admin/master-instansi')->with('message', 'Impor dibatalkan. Tidak ada instansi yang ditambahkan.');
    }
}
