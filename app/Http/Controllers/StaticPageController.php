<?php

namespace App\Http\Controllers;

use App\Services\SeoService;
use Illuminate\Contracts\View\View;

/**
 * Statik sahifalar. Marshrut faylidagi closure'lar o'rniga: u yerda meta
 * matnlari `__()` siz yozilgani uchun barcha tillarda inglizcha chiqardi.
 */
class StaticPageController extends Controller
{
    public function __construct(
        protected SeoService $seoService,
    ) {}

    public function privacy(): View
    {
        return $this->page('privacy', __('Privacy Policy'), __('Read our privacy policy to understand how SPORTTV.PRO collects and uses data.'));
    }

    public function terms(): View
    {
        return $this->page('terms', __('Terms of Service'), __('Terms and conditions for using SPORTTV.PRO live sports streaming service.'));
    }

    public function dmca(): View
    {
        return $this->page('dmca', __('DMCA Policy'), __('SPORTTV.PRO DMCA takedown policy and copyright information.'));
    }

    public function help(): View
    {
        return $this->page('help', __('Help Center'), __('Find answers to common questions about live sports streaming on SPORTTV.PRO.'));
    }

    public function contact(): View
    {
        return $this->page('contact', __('Contact Us'), __('Get in touch with SPORTTV.PRO support team for help or to report issues.'));
    }

    /** @param  string  $name  Marshrut nomi ham, view nomi ham shu. */
    private function page(string $name, string $title, string $description): View
    {
        return view("pages.static.{$name}", [
            'seo' => $this->seoService->meta($title, $description),
            'hreflangs' => $this->seoService->hreflangsForRoute($name),
        ]);
    }
}
