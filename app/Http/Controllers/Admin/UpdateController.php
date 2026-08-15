<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditService;
use App\Services\SharedHostingUpdateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class UpdateController extends Controller
{
    public function show(Request $request, SharedHostingUpdateService $updates): View
    {
        $token = $request->session()->get('pomobo.update_token');

        return view('admin.update.show', [
            'available' => $updates->isAvailable(),
            'uploadLimit' => ini_get('upload_max_filesize') ?: 'unknown',
            'postLimit' => ini_get('post_max_size') ?: 'unknown',
            'pending' => is_string($token) ? $updates->describe($token) : null,
        ]);
    }

    public function store(Request $request, SharedHostingUpdateService $updates): RedirectResponse
    {
        abort_unless($updates->isAvailable(), 404);
        $request->validate([
            'package' => ['required', 'file', 'mimes:zip', 'max:'.(int) ceil((int) config('update.max_archive_bytes') / 1024)],
        ]);
        try {
            $result = $updates->prepare($request->file('package'));
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['package' => $exception->getMessage()]);
        }
        $request->session()->put('pomobo.update_token', $result['token']);

        return redirect()->route('admin.update.show')
            ->with('status', __('ui.update.prepared', ['version' => $result['version']]))
            ->with('update_backup', __('ui.update.backup', ['name' => $result['backup']]));
    }

    public function deploy(Request $request, SharedHostingUpdateService $updates): never
    {
        $token = $this->token($request);
        try {
            $updates->deployAndExit($token);
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['package' => $exception->getMessage()]);
        }
    }

    public function finalize(
        Request $request,
        SharedHostingUpdateService $updates,
        AuditService $audit,
    ): RedirectResponse {
        try {
            $result = $updates->finalize($this->token($request));
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['package' => $exception->getMessage()]);
        }
        $request->session()->forget('pomobo.update_token');
        $request->session()->put('pomobo.update_backup', $result['backup']);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $audit->record('application.updated', $user, null, [
            'version' => $result['version'],
            'backup' => $result['backup'],
        ]);

        return redirect()->route('admin.update.show')
            ->with('status', __('ui.update.success', ['version' => $result['version']]))
            ->with('update_backup', __('ui.update.backup', ['name' => $result['backup']]));
    }

    public function manualFinalize(
        Request $request,
        SharedHostingUpdateService $updates,
        AuditService $audit,
    ): RedirectResponse {
        try {
            $result = $updates->finalizeManualUpload();
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['update' => $exception->getMessage()]);
        }
        $request->session()->put('pomobo.update_backup', $result['backup']);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $audit->record('application.manual_update_finalized', $user, null, [
            'version' => $result['version'],
            'backup' => $result['backup'],
        ]);

        return redirect()->route('admin.update.show')
            ->with('status', __('ui.update.manual_success', ['version' => $result['version']]))
            ->with('update_backup', __('ui.update.backup', ['name' => $result['backup']]));
    }

    public function backup(Request $request, SharedHostingUpdateService $updates): BinaryFileResponse
    {
        $token = $request->session()->get('pomobo.update_token');
        if (is_string($token) && $updates->describe($token) !== null) {
            $path = $updates->backupPath($token);
        } else {
            $name = $request->session()->get('pomobo.update_backup');
            abort_unless(is_string($name), 404);
            $path = $updates->namedBackupPath($name);
        }

        return response()->download($path, basename($path), [
            'Content-Type' => 'application/zip',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function token(Request $request): string
    {
        $token = $request->session()->get('pomobo.update_token');
        abort_unless(is_string($token), 404);

        return $token;
    }
}
