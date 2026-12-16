<?php

namespace App\Modules\Shop\Presentation\Http\ViewComposers;

use App\Modules\Setting\Entity\Settings;
use Illuminate\View\View;

readonly class WebComposer
{
    public function __construct(private Settings $service)
    {

    }
    public function compose(View $view): void
    {
        $view->with('web', $this->service->web);
        $view->with('config', config('shop.frontend'));
    }
}
