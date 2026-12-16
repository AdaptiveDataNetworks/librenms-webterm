# Compatibility

## LibreNMS

WebTerm requires the LibreNMS **v2 plugin system** — the Composer-package plugin architecture built on Laravel package auto-discovery, using `librenms/plugin-interfaces`.

!!! note "Minimum version is being established"

    The exact minimum LibreNMS release is being pinned against the changelog entry that stabilised `PluginManagerInterface::publishHook` and the five hook interfaces. Until that is confirmed, this table will not assert a number it cannot back up. CI resolves and installs WebTerm against LibreNMS `master` nightly.

!!! warning "LibreNMS with named device-tab routes needs WebTerm 1.1.5+"

    LibreNMS moved device tabs from a catch-all route to one named route per
    tab, and now builds the tab bar with `route('device.' . $slug)`. WebTerm
    1.1.4 and earlier register the tab without a matching route, so generating
    the link throws and **every device page the terminal is enabled on returns
    a 500** — see [Troubleshooting](../gateway/troubleshooting.md).

    1.1.5 registers the route and will not draw the tab unless it resolves, so
    it is safe on both the old and the new arrangement.

## PHP

| | |
|---|---|
| WebTerm requires | 8.2+ |
| WebTerm is tested on | 8.2, 8.3, 8.4, 8.5 |
| Current LibreNMS requires | **8.4+** |

WebTerm's own floor stays at 8.2 so it still installs on an older LibreNMS. In practice the floor that binds you is LibreNMS's: current `master` declares `"php": "^8.4"`, so a current LibreNMS is already running 8.4 or newer and WebTerm runs on whatever it runs on.

The nightly integration job reads the requirement out of the LibreNMS checkout it is testing rather than pinning a version, because pinning one is how that job went red and stayed red: LibreNMS moved to 8.4, the job kept asking for 8.2, and `composer install` failed before a single test ran.

## Gateway platforms

| Platform | Status |
|---|---|
| linux/amd64 | Supported |
| linux/arm64 | Supported |
| darwin, freebsd, armv7 | Not built — we would be promising a platform we do not test |

## SSH algorithms

The gateway uses Go's `golang.org/x/crypto/ssh`, which does **not** implement some algorithms found on older equipment:

- `aes192-cbc`, `aes256-cbc`
- `hmac-md5`

No configuration profile can enable these — they are absent from the library, not disabled by policy. Devices offering only these cannot be reached through WebTerm and should continue to use your existing `ssh://` links or a console server.

This is a genuine functional gap relative to a native SSH client, and it lands on exactly the ageing equipment whose console access often matters most. We would rather state it here than have you discover it during a change window.

## Protocol version skew

The plugin and the gateway version independently, and LibreNMS's updater re-resolves the plugin without touching the gateway binary. Mismatch is the normal state.

| Skew | Behaviour |
|---|---|
| Same version | Normal operation |
| Any protocol mismatch | Refused. The plugin raises `GatewayVersionException` and the session is not created |

Check with `./lnms webterm:doctor`.
