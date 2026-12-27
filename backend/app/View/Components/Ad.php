<?php

namespace App\View\Components;

use App\Services\AdService;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class Ad extends Component
{
    public ?string $adHtml = null;

    /**
     * @param  string  $slot  The ad slot key (e.g. 'header_banner', 'sidebar_top')
     * @param  string|null  $class  Extra CSS classes for the wrapper div
     */
    public function __construct(
        public string $slot,
        public ?string $class = null,
    ) {
        try {
            $adService = app(AdService::class);

            $ip = request()->ip();
            $countryCode = $adService->detectCountry($ip);

            $this->adHtml = $adService->getAdForSlot($this->slot, $countryCode);
        } catch (\Exception $e) {
            // Silently skip — table may not exist yet (migration not run)
            $this->adHtml = null;
        }
    }

    /**
     * Don't render the component if there's no ad to show.
     */
    public function shouldRender(): bool
    {
        return ! empty($this->adHtml);
    }

    public function render(): View|Closure|string
    {
        return view('components.ad');
    }
}
