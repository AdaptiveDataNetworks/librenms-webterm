<?php

declare(strict_types=1);

use AdaptiveDataNetworks\WebTerm\Http\Controllers\AdminController;
use AdaptiveDataNetworks\WebTerm\Http\Controllers\SessionController;
use AdaptiveDataNetworks\WebTerm\Http\Middleware\EnsureWebTermAdmin;
use AdaptiveDataNetworks\WebTerm\Http\Middleware\EnsureWebTermEnabled;
use AdaptiveDataNetworks\WebTerm\Librenms\DeviceTabPresenter;
use App\Http\Controllers\DeviceController as CoreDeviceController;
use Illuminate\Support\Facades\Route;

/*
| Registered while the plugin is enabled -- but NOT unregistered when it is
| disabled. `lnms plugin:enable` runs route:cache; `lnms plugin:disable` updates
| a column and nothing else, so a cached route table keeps serving these paths
| after a disable, including the automatic disable LibreNMS performs when a hook
| throws. Every route here therefore re-checks state per request rather than
| relying on having been absent from registration.
|
| 'web' brings session and CSRF; 'auth' is LibreNMS's own guard. The throttle
| bounds how fast an attacker with a valid session can probe device ids or
| grind step-up codes.
*/

Route::middleware(['web', 'auth', EnsureWebTermEnabled::class])
    ->prefix('plugin/webterm')
    ->name('webterm.')
    ->group(function (): void {
        Route::post('session', [SessionController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('session.store');

        Route::post('stepup', [SessionController::class, 'stepUp'])
            ->middleware('throttle:10,1')
            ->name('stepup');
    });

/*
| The admin console. Gated on WebTerm's own admin ability, never on a core Gate
| ability: LibreNMS registers a Gate::before that returns true for every ability
| when the user holds the admin role, which would hand the console to every
| LibreNMS admin. EnsureWebTermAdmin also re-checks that the plugin is still
| enabled, and returns 404 rather than 403 so an unauthorised account cannot
| tell the console apart from a path that does not exist.
|
| No closures: a closure in a route file breaks route:cache for the whole
| LibreNMS application, not just for this plugin.
|
| Two groups, and the split is the point.
|
| Reading the console and writing a setting survive the kill switch, because
| `webterm:config set enabled false` used to lock the operator out of the only
| browser control that could set it back: EnsureWebTermEnabled runs before
| EnsureWebTermAdmin, so the redirect after the write 403'd and the success
| message was never seen.
|
| Every other write does NOT survive it. An operator who switches WebTerm off to
| contain an incident must not be left with a live grant-writing surface -- that
| is the whole reason the check is per-request rather than assumed from route
| registration. So the switch still closes the console's write surface; it just
| no longer closes the door behind itself.
*/
Route::middleware(['web', 'auth', EnsureWebTermAdmin::class])
    ->prefix('plugin/webterm/admin')
    ->name('webterm.admin.')
    ->group(function (): void {
        Route::get('/', [AdminController::class, 'index'])->name('index');

        Route::post('settings', [AdminController::class, 'storeSetting'])
            ->middleware('throttle:30,1')->name('settings.store');
    });

Route::middleware(['web', 'auth', EnsureWebTermEnabled::class, EnsureWebTermAdmin::class])
    ->prefix('plugin/webterm/admin')
    ->name('webterm.admin.')
    ->group(function (): void {
        Route::post('targets', [AdminController::class, 'toggleTarget'])->name('targets.toggle');
        Route::post('grants', [AdminController::class, 'storeGrant'])->name('grants.store');
        Route::post('grants/delete', [AdminController::class, 'destroyGrant'])->name('grants.destroy');
        Route::post('abilities', [AdminController::class, 'storeAbility'])->name('abilities.store');
        Route::post('abilities/delete', [AdminController::class, 'destroyAbility'])->name('abilities.destroy');
        Route::post('sessions/kill', [AdminController::class, 'killSession'])->name('sessions.kill');

        // Writes that carry or destroy a secret are throttled harder than the
        // read-only console: an admin session should not be usable to grind
        // through credential writes unnoticed.
        Route::post('targets/save', [AdminController::class, 'storeTarget'])
            ->middleware('throttle:30,1')->name('targets.save');
        Route::post('credentials', [AdminController::class, 'storeCredential'])
            ->middleware('throttle:10,1')->name('credentials.store');
        Route::post('credentials/delete', [AdminController::class, 'destroyCredential'])
            ->middleware('throttle:10,1')->name('credentials.destroy');
        Route::post('targets/group', [AdminController::class, 'enableGroup'])
            ->middleware('throttle:10,1')->name('targets.group');
    });

/*
| The device tab's own route.
|
| LibreNMS used to serve /device/{id}/{tab} from a catch-all, and fell back to
| renderLegacyTab() when a tab's view did not resolve. It now registers one
| named route per tab -- from a hardcoded list in its own routes/web.php, NOT
| from PageTabs::$tabsClasses -- and resources/views/components/device/
| page-tabs.blade.php builds every link with route('device.' . $tab->slug()).
| (librenms/librenms#21346 and #21375.)
|
| So a tab spliced into $tabsClasses with no matching route name does not
| degrade to a broken link. route() throws RouteNotFoundException while the tab
| bar renders, and the tab bar is drawn by <x-device.page> on EVERY device tab
| -- so the whole device page 500s, for every device the tab is visible on.
| That is what 1.1.4 did on current LibreNMS.
|
| One registration covers both eras. DeviceController::index reads the tab from
| a route default (`$request->route('tab')`), and did so before the change too,
| so the shape below is what core's own loop produces. On an older LibreNMS the
| catch-all is registered by core's RouteServiceProvider -- an app provider,
| which boots after package providers like ours -- but ours is matched first and
| lands in the same controller, so the outcome is identical either way.
|
| Registered unconditionally, with no class_exists() guard. ::class is resolved
| at compile time and never autoloads, and Laravel resolves a controller only
| when a route is dispatched -- so naming core's controller costs nothing where
| core is absent, and the name exists in the standalone suite too.
|
| The guard that matters is the other one, in DeviceTabPresenter::visibleFor.
| It covers the case this registration cannot: a route table cached before this
| version was installed. The splice into $tabsClasses happens at boot and is
| never cached, so an upgraded plugin with a stale route cache would register
| the tab and still have no route for it -- the same 500, arriving on upgrade
| rather than on install.
*/
Route::middleware(['web', 'auth'])
    ->prefix('device/{device}')
    ->name('device.')
    ->group(function (): void {
        Route::get(DeviceTabPresenter::SLUG, [CoreDeviceController::class, 'index'])
            ->whereNumber('device')
            ->defaults('tab', DeviceTabPresenter::SLUG)
            ->name(DeviceTabPresenter::SLUG);
    });
