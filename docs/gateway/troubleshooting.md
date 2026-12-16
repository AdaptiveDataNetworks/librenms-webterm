# Gateway troubleshooting

Symptom first. Every entry ends with something to run.

## Every device page is a 500 after a LibreNMS update

??? failure "Route [device.webterm] not defined."

    WebTerm 1.1.4 and earlier are incompatible with a LibreNMS that registers
    device tabs as named routes.

    LibreNMS used to serve `/device/{id}/{tab}` from a catch-all. It now
    registers one named route per tab and builds the tab bar with
    `route('device.' . $slug)`. WebTerm adds its tab to the list core iterates,
    but core registers routes only for its own tabs — so generating the link
    throws, and the tab bar is drawn on *every* device tab, not just the
    terminal one.

    Only devices WebTerm is enabled on are affected; the rest render normally.

    Upgrade to 1.1.5 or later. There is no `plugin:update` command — re-running
    `plugin:add` without a version is the upgrade, because it re-resolves the
    constraint to the newest matching release:

    ```bash
    # LibreNMS server, as the librenms user
    ./lnms plugin:add adaptivedatanetworks/librenms-webterm
    php artisan route:clear
    ```

    `route:clear` is not optional. The tab is registered at boot and never
    cached, but routes are, so a cached route table written before the upgrade
    will not contain the tab's route.

    LibreNMS also picks this up on its own next update — `daily.sh` re-resolves
    every plugin from `composer.plugins.json` — so an install that updates
    regularly will repair itself without you doing anything. The commands above
    are for not waiting. The gateway does not need upgrading for this: the
    protocol is unchanged in 1.1.5.

    If you cannot upgrade yet, the kill switch restores every device page
    immediately — the tab stops being drawn, so the link is never generated:

    ```bash
    # LibreNMS server, as the librenms user
    ./lnms webterm:config set enabled false
    ```

    From 1.1.5 WebTerm checks the route exists before drawing the tab, so this
    degrades to a missing tab rather than a broken page. If the tab is missing
    after an upgrade, clear the route cache — a cached route table written
    before the upgrade will not contain it:

    ```bash
    # LibreNMS server, as the librenms user
    php artisan route:clear
    ```

## The terminal button does not appear

The panel renders nothing at all when the device is not an enabled target — most devices in an estate never will be, and a permanent "not configured" box on every device page would be noise.

```bash
./lnms webterm:target:enable --device=core-sw-01 --principal=netops
./lnms webterm:why --user=you --device=core-sw-01
```

If `webterm:why` says `device_not_visible`, the problem is LibreNMS's own device permissions, not WebTerm.

## "Could not open a terminal"

Run the authoritative check:

```bash
./lnms webterm:why --user=you --device=core-sw-01
```

It runs the real authorization path and prints the exact command that fixes the failing step.

## It connects, then disconnects after about a minute

`proxy_read_timeout` in nginx defaults to **60 seconds**. The gateway pings every 20 seconds, but the proxy has to allow the connection to stay open:

```nginx
proxy_read_timeout 3600s;
```

See [reverse proxy](../operate/reverse-proxy.md).

## Output arrives in bursts, or the terminal feels laggy

Proxy buffering. The terminal is an interactive stream, and buffering it defeats the point:

```nginx
proxy_buffering off;
```

## The browser network tab shows 403 with `X-WebTerm-Reject: origin`

`WEBTERM_ALLOWED_ORIGINS` does not include the origin your browser is using. Use the exact value, scheme included, then restart the gateway.

??? failure "origin not permitted"

    ```bash
    # /etc/librenms-webterm/gateway.env
    WEBTERM_ALLOWED_ORIGINS=https://librenms.example.com
    ```

    ```bash
    systemctl restart librenms-webterm-gw
    ```

## The gateway will not start

??? failure "shared secret matches a value published in documentation"

    Someone copy-pasted an example. Generate a real one:

    ```bash
    librenms-webterm-gw init --path /etc/librenms-webterm/gateway.secret --force
    ```

    Then make sure LibreNMS reads the same file.

??? failure "refusing to bind a non-loopback address"

    The control plane has no transport security. Bind loopback and proxy to it. Only inside a container with no published ports is `WEBTERM_INSECURE_CONTROL_PLANE=true` appropriate.

??? failure "reading shared secret ... no such file or directory"

    ```bash
    librenms-webterm-gw init --path /etc/librenms-webterm/gateway.secret
    ```

## "gateway.secret exists but is not readable"

The gateway installs the secret as `root:librenms-webterm` mode `0640`, so
LibreNMS reads it via group membership. **Do not regenerate the secret** --
the file is fine, the permissions are not.

```bash
# as root
usermod -a -G librenms-webterm librenms
chown root:librenms-webterm /etc/librenms-webterm/gateway.secret
chmod 0640 /etc/librenms-webterm/gateway.secret
systemctl restart php-fpm          # or php8.2-fpm, php-fpm74, ... on your distro
```

Then start a **fresh** shell before re-running doctor -- group membership does
not reach processes that are already running, including your current login:

```bash
exit
su - librenms
cd /opt/librenms && ./lnms webterm:doctor
```

Installs from 1.0.4 onward add the LibreNMS user to that group automatically.

## "The gateway rejected our credentials"

LibreNMS and the gateway are reading different secrets.

```bash
# on the gateway host
sha256sum /etc/librenms-webterm/gateway.secret

# as the librenms user
./lnms webterm:config get gateway.secret_file
sha256sum "$(./lnms webterm:config get gateway.secret_file)"
```

The two hashes must match. If LibreNMS cannot read the file at all, add the web user to the `librenms-webterm` group and restart php-fpm — group changes do not affect running processes.

## The host key was rejected

??? failure "The device presented a different SSH host key than the one pinned"

    This is either a legitimate key change or an interception. **Do not clear the pin reflexively.** Compare the fingerprint against the device itself first:

    ```bash
    ./lnms webterm:hostkey-scan --device=core-sw-01
    ```

    If the change is expected:

    ```bash
    ./lnms webterm:hostkey-reset --device=core-sw-01 --reason="firmware upgrade 2026-09-06"
    ./lnms webterm:hostkey-scan --device=core-sw-01
    ```

    The reason is written to the audit trail, because clearing a pin is exactly what an attacker would want done after substituting a device.

## An old device will not connect at all

The gateway uses Go's `x/crypto/ssh`, which does not implement `aes192-cbc`, `aes256-cbc` or `hmac-md5`. No configuration can enable them — they are absent from the library. Try the legacy profile first:

```bash
./lnms webterm:target:enable --device=old-switch --principal=admin --profile=legacy
```

If that does not help, the device is out of reach and should stay on your existing `ssh://` links or a console server. See [compatibility](../reference/compatibility.md).

## Sessions show as live in LibreNMS but not on the gateway

The reconciler is not running.

```bash
./lnms webterm:reconcile
```

If that fixes it, Laravel's scheduler is not firing. Check your LibreNMS cron.

## "The device could not be reached" / "The device refused the SSH session"

These are different failures and the terminal now says which.

**Could not be reached** (close code 4503) means no TCP connection to port 22 —
routing, a firewall, or nothing listening. The device was never spoken to.

**Refused the SSH session** (close code 4502) means the connection succeeded and
the SSH layer said no. The message names which: a rejected credential, no common
algorithm, or a refused PTY.

Either way the gateway logs the underlying error, which is more specific than
anything the browser is told:

```bash
# LibreNMS server, as root
journalctl -u librenms-webterm-gw -n 50 --no-pager | grep 'ssh dial failed'
```

That line carries the session id, the target IP the gateway actually dialled,
and the real error string.

| What the log says | What to do |
|---|---|
| `connection refused` | Nothing is listening on 22 at that address. Check the IP with `webterm:credentials:explain --device=<device>` and the device's own SSH service. |
| `i/o timeout` | A firewall is dropping it, or the address is wrong. The gateway dials from the LibreNMS host, so test from there: `nc -vz <ip> 22`. |
| `unable to authenticate` | The stored credential was rejected. The login used is the target's **principal**, not the credential's username — `webterm:credentials:explain --device=<device>` shows both. |
| `no common algorithm` | Older equipment. `webterm:target:enable --device=<device> --profile=legacy`. |
| `pty-req failed` | The login worked but the device would not allocate a terminal — common on appliances with a restricted shell. |
