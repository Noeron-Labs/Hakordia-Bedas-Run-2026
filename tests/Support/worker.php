<?php

use App\Models\Invitation;
use App\Models\User;
use App\Services\Admission;
use App\Services\BibNumbers;
use App\Services\InstitutionImport;
use App\Services\Operations;
use App\Services\Registration;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$data = json_decode(base64_decode($argv[2]), true, flags: JSON_THROW_ON_ERROR);
$start = (float) $argv[3];
while (microtime(true) < $start) {
    usleep(1000);
}
try {
    if (isset($data['guardian_source'])) {
        config(['filesystems.disks.local.root' => $data['guardian_directory']]);
        $data['input']['guardian_consent'] = new UploadedFile($data['guardian_source'], 'surat.pdf', 'application/pdf', null, true);
        if ($data['input']['has_companion'] ?? false) {
            $data['input']['companion']['guardian_consent'] = new UploadedFile($data['guardian_source'], 'surat.pdf', 'application/pdf', null, true);
        }
    }
    $registration = app(Registration::class);
    $ops = app(Operations::class);
    $result = match ($argv[1]) {
        'admissionPoll' => array_map(fn ($id) => (new Admission($data['settings'], config('app.key')))->poll($id), $data['visitors']),
        'cancelInstitutionImport' => app(InstitutionImport::class)->cancel($data['id'], $data['user']),
        'importInstitutions' => app(InstitutionImport::class)->commit($data['preview'], $data['user']),
        'book' => $registration->locked(fn () => app(BibNumbers::class)->book(Invitation::findOrFail($data['draft']), $data['number'])),
        'reserve' => $registration->reserve($data['input'], $data['owner'], $data['grant'] ?? null)->id,
        'submitInvitation' => $registration->submitInvitation($data['input'], $data['owner'], $data['grant'])->id,
        'submit' => $registration->submit($data['id'], $data['owner'], $data['input'])->id,
        'approve' => $registration->approve($data['id'], User::findOrFail($data['reviewer']))->id,
        'cancelTicket' => $registration->cancelTicket($data['id'], User::findOrFail($data['reviewer']), 'Pembatalan sintetis concurrency'),
        'reject' => $registration->reject($data['id'], User::findOrFail($data['reviewer']), 'Penolakan sintetis')->id,
        'confirm' => $registration->approve($registration->submit($data['id'], $data['owner'], $data['input'])->id, User::findOrFail($data['reviewer']))->id,
        'expire' => $registration->expire(),
        'collect' => $ops->collect($data['token'], $data['user'], $data['input'] ?? [])['id'],
        'scanBooth' => $ops->scanBooth($data['booth'], $data['token'], $data['key'], $data['user']),
        'enqueue' => $ops->enqueue($data['booth'], $data['token'], $data['key']),
    };
    echo json_encode(['ok' => true, 'result' => $result]);
} catch (ValidationException|HttpException $e) {
    echo json_encode(['ok' => false, 'type' => get_class($e)]);
} catch (Throwable $e) {
    fwrite(STDERR, get_class($e).': '.$e->getMessage());
    exit(2);
}
