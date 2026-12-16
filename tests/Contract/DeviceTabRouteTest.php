<?php

declare(strict_types=1);

use AdaptiveDataNetworks\WebTerm\Librenms\DeviceTabPresenter;

/*
| How LibreNMS turns a device tab into a link.
|
| This is the contract that broke in production and that nothing here caught.
|
| The symbol tests next door assert that everything we NAME still exists. That
| is blind to the failure that actually happened: LibreNMS removed nothing. It
| added an obligation. Tabs moved from a catch-all route to one named route per
| tab (librenms/librenms#21346, #21375), the tab bar started building every
| href with route('device.' . $slug), and a tab in PageTabs::$tabsClasses with
| no such route name began throwing RouteNotFoundException while the bar
| rendered -- which takes down the whole device page, every tab of it, for every
| device the tab is visible on. Every symbol we name still existed throughout.
|
| So this is a tripwire on the mechanism rather than on a name. It does not
| prove the link resolves end to end -- that needs a booted LibreNMS with a
| database, which this suite deliberately does not have. It proves that the
| mechanism we register for is still the mechanism core uses, and fails with
| instructions when it is not.
*/

function corePath(string $relative): ?string
{
    $root = getenv('WEBTERM_LIBRENMS_PATH');

    if (! is_string($root) || $root === '') {
        return null;
    }

    $path = rtrim($root, '/').'/'.ltrim($relative, '/');

    return is_file($path) ? $path : null;
}

$needsCore = fn (): bool => ! is_string(getenv('WEBTERM_LIBRENMS_PATH'))
    || getenv('WEBTERM_LIBRENMS_PATH') === '';

$skipReason = 'LibreNMS core not installed; this runs in the integration job.';

it('still builds device tab links with a named route', function () {
    $relative = 'resources/views/components/device/page-tabs.blade.php';
    $blade = corePath($relative);

    expect($blade)->not->toBeNull(
        "LibreNMS no longer ships {$relative}. The device tab bar has moved or been rewritten: "
        .'find how tab links are generated now and check that our route registration in routes/web.php still satisfies it.'
    );

    $markup = (string) file_get_contents($blade);

    // The call core makes today, matched loosely enough to survive reformatting
    // but not a change of mechanism. If this stops matching, the tab-link
    // mechanism has changed and our registration may no longer be what core
    // needs -- which is precisely the failure this file exists for.
    //
    // NOT toContain(): it is variadic and takes no message, so a second
    // argument becomes a second NEEDLE. This test first failed for exactly
    // that reason -- its own guidance text was being searched for in core's
    // blade. Only expectations with an explicit $message parameter can carry
    // one; toBeTrue, toBeFalse and toMatch do, toContain does not.
    $usesNamedRoute = (bool) preg_match(
        '/route\(\s*\'device\.\'\s*\.\s*\$tab->slug\(\)/',
        $markup
    );

    expect($usesNamedRoute)->toBeTrue(
        'LibreNMS no longer builds device tab links with route(\'device.\' . $tab->slug()). '
        .'Read '.$relative.' and work out what it needs now. If it still needs a named route, keep '
        .'the registration in routes/web.php; if it has gone back to a path or a url() helper, the '
        .'registration is harmless but this test should be updated to describe the new contract.'
    );
})->skip($needsCore, $skipReason);

it('does not register our tab route for us', function () {
    $relative = 'routes/web.php';
    $routes = corePath($relative);

    expect($routes)->not->toBeNull("LibreNMS no longer ships {$relative}.");

    $source = (string) file_get_contents($routes);

    // Core registers its own tabs from a hardcoded list, not by walking
    // PageTabs::$tabsClasses -- so a plugin's tab never gets a route for free.
    // If that ever changes and core starts registering ours, our own
    // registration would collide on the name; this is the warning for it.
    expect(str_contains($source, "'".DeviceTabPresenter::SLUG."'"))->toBeFalse(
        'LibreNMS core now mentions our tab slug in its own routes. If it has started registering '
        .'routes for plugin tabs, the registration in our routes/web.php is now a duplicate and '
        .'should be removed.'
    );
})->skip($needsCore, $skipReason);

it('still exposes the tab list we splice into', function () {
    $relative = 'app/View/Components/Device/PageTabs.php';
    $component = corePath($relative);

    expect($component)->not->toBeNull("LibreNMS no longer ships {$relative}.");

    $source = (string) file_get_contents($component);

    // Not a symbol check -- PageTabs existing is covered next door. This is
    // about the property staying PUBLIC and STATIC, because the whole
    // registration is an append to it from outside the class.
    expect($source)->toMatch('/public\s+static\s+array\s+\$tabsClasses/',
        'PageTabs::$tabsClasses is no longer a public static array. The device tab is registered by '
        .'appending to it from WebTermServiceProvider::registerDeviceTab(); if it has become '
        .'readonly, private, or a different shape, that registration silently stops working.'
    );
})->skip($needsCore, $skipReason);
