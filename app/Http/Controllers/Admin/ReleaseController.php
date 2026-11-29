<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\Admin\AdminDomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AcknowledgeReleaseRequest;
use App\Http\Requests\Admin\AdminReleaseHistoryRequest;
use App\Services\Admin\ReleaseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

class ReleaseController extends Controller
{
    public function index(AdminReleaseHistoryRequest $request, ReleaseService $releaseService): View
    {
        $admin = $request->user();
        abort_unless($admin?->isAdmin() === true, 403);

        $releases = $releaseService->all();
        $acknowledgedVersions = array_fill_keys($releaseService->acknowledgedVersionsFor($admin), true);

        $reopenVersionRaw = is_string($request->validated('rever')) ? $request->validated('rever') : '';
        $reopenedRelease = $reopenVersionRaw !== '' ? $releaseService->find($reopenVersionRaw) : null;

        return view('admin.help.versions', [
            'releases' => $releases,
            'currentRelease' => $releaseService->current(),
            'acknowledgedVersions' => $acknowledgedVersions,
            'reopenedRelease' => $reopenedRelease,
        ]);
    }

    public function acknowledge(
        AcknowledgeReleaseRequest $request,
        ReleaseService $releaseService,
    ): JsonResponse|RedirectResponse {
        $admin = $request->user();
        abort_unless($admin?->isAdmin() === true, 403);

        $version = (string) $request->validated('version');

        try {
            $ack = $releaseService->acknowledge($admin, $version);
        } catch (AdminDomainException $exception) {
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'message' => $exception->getMessage(),
                ], 422);
            }

            return redirect()
                ->back()
                ->withErrors(['release' => $exception->getMessage()]);
        } catch (Throwable $exception) {
            // Falha transitória ao persistir ciência nunca deve bloquear a utilização do painel
            Log::warning('Não foi possível registrar ciência de versão administrativa.', [
                'version' => $version,
                'error' => $exception->getMessage(),
            ]);

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'non_blocking' => true,
                    'message' => 'Não foi possível salvar a confirmação agora, mas você pode continuar usando o painel normalmente.',
                ], 200);
            }

            return redirect()->back();
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'version' => $ack->version,
            ]);
        }

        return redirect()
            ->back()
            ->with('status', "Novidades da versão {$ack->version} marcadas como lidas.");
    }
}
