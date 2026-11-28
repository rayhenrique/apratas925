<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\Admin\AdminDomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateStoreSettingRequest;
use App\Models\StoreSetting;
use App\Services\Admin\StoreSettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class StoreSettingController extends Controller
{
    public function __construct(
        private readonly StoreSettingService $settingService,
    ) {}

    public function edit(): View
    {
        $setting = $this->settingService->current();
        $this->authorize('view', $setting);

        return view('admin.settings.edit', [
            'setting' => $setting,
            'mercadoPagoEnabled' => (bool) config('store.checkout.mercado_pago_enabled', false),
        ]);
    }

    public function update(UpdateStoreSettingRequest $request): RedirectResponse
    {
        $current = $this->settingService->current();
        $this->authorize('update', $current instanceof StoreSetting ? $current : new StoreSetting);

        try {
            $this->settingService->update($request->validated());
        } catch (AdminDomainException $exception) {
            return redirect()
                ->back()
                ->withInput()
                ->withErrors(['settings' => $exception->getMessage()]);
        }

        return redirect()
            ->route('admin.settings.edit')
            ->with('status', 'Configurações da loja atualizadas com sucesso.');
    }
}
