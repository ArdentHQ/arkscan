<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Laravel\Dusk\Browser;

beforeEach(function () {
    $this->withoutExceptionHandling();

    Cache::flush();
});

it('should show the page', function ($resolution) {
    $this->browse(function (Browser $browser) use ($resolution) {
        $browser->resize($resolution['width'], $resolution['height']);

        $browser->visitRoute('contact')
            ->waitForText(trans('pages.support.additional'))
            ->assertSee(trans('pages.support.title'))
            ->assertSee(config('mail.contact_email'))
            ->assertPresent('a[href="https://x.com/Ardent_HQ"]')
            ->assertPresent('a[href="https://github.com/ArdentHQ"]');
    });
})->with('resolutions');

it('should link the send email button to a mailto', function ($resolution) {
    $this->browse(function (Browser $browser) use ($resolution) {
        $browser->resize($resolution['width'], $resolution['height']);

        $browser->visitRoute('contact')
            ->waitForText(trans('pages.support.send_email'))
            ->assertSeeLink(trans('pages.support.send_email'))
            ->assertAttribute(
                'a[href^="mailto:"]',
                'href',
                'mailto:'.config('mail.contact_email'),
            );
    });
})->with('resolutions');

dataset('resolutions', [
    'desktop' => [['width' => 1280, 'height' => 1024]],
    'lg'      => [['width' => 1024, 'height' => 768]],
    'md-lg'   => [['width' => 960, 'height' => 667]],
    'md'      => [['width' => 768, 'height' => 1024]],
    'sm'      => [['width' => 640, 'height' => 960]],
    'xs'      => [['width' => 370, 'height' => 844]],
]);
