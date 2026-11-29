<?php

namespace App\View\Composers;

use App\Services\Admin\ReleaseService;
use Illuminate\View\View;

class AdminLayoutComposer
{
    public function __construct(
        private readonly ReleaseService $releaseService,
    ) {}

    public function compose(View $view): void
    {
        $data = $view->getData();

        if (! array_key_exists('currentAppVersion', $data)) {
            $view->with('currentAppVersion', $this->releaseService->currentVersion());
        }
    }
}
