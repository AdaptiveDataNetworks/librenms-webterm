# Changelog

All notable changes to this project are documented here.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

Plugin and gateway are released together and share a version number, but they are **installed separately** and each supports exactly one protocol version. There is no skew tolerance: any mismatch is refused before the terminal opens, and the plugin raises `GatewayVersionException` rather than creating a session. Run `./lnms webterm:doctor` after upgrading either.

## [1.1.5] - 2026-12-16

**Every device page WebTerm was enabled on returned a 500 on current LibreNMS.**
Upgrade before your next LibreNMS update if you have not already hit it.

LibreNMS moved device tabs from a catch-all route to one named route per tab
(librenms/librenms#21346, #21375) and now builds the tab bar with
`route('device.' . $tab->slug())`. It registers routes only for its own tabs,
from a hardcoded list — never from the list a plugin appends to. So our tab had
no route name to generate from, `route()` threw `RouteNotFoundException` while
the tab bar rendered, and the tab bar is drawn on *every* device tab. The whole
page died, not just ours. Devices with no enabled target were unaffected, which
is why it looked intermittent.

Nothing was renamed or removed upstream, which is why the contract suite stayed
green through all of it: it asserts that the symbols we name still exist, and
they all did. LibreNMS added an obligation rather than taking a symbol away.

The nightly integration job should still have caught it, and could not: it had
been failing at `composer install` for weeks, because LibreNMS master moved to
`"php": "^8.4"` while the job pinned 8.2. It never reached a test. The job that
existed to catch upstream drift had been testing nothing, and nobody was told.

### Fixed

- **The device tab registers its own route.** One registration serves both the
  old catch-all and the new named-route arrangement — `DeviceController::index`
  reads the tab from a route default and did so before the change too, so no
  version detection is needed.
- **The tab is not drawn when its route is missing.** Registration alone cannot
  cover the upgrade path: the tab is spliced into core's list at boot and is
  never cached, but routes are, so a plugin upgraded without `route:clear` would
  hit the same 500. Checked at request time, because at boot the answer is
  untrustworthy — core's `RouteServiceProvider` boots after package providers,
  and a cached route table is not loaded yet when ours boots. A missing route
  now costs a missing tab, which is what every other failure in this
  registration already cost.
- **`Verify the systemd unit` failed on every pull request.** `systemd-analyze
  verify` parses the whole unit tree, so it reports on units the runner image
  ships; an image update started emitting `CPUAccounting=` warnings for three of
  them. The check filtered only our own expected complaint. It is scoped to our
  unit now, and asserts that the expected line is actually present, so the
  filter cannot rot into a no-op that passes forever.
- **The contract step hid its own failures.** Under `bash -e`, a non-zero pest
  inside `$( )` aborted the step at the assignment — before the line that prints
  the output. The first real contract failure in weeks arrived as a bare
  `exit code 1`. That step already existed to stop the suite failing invisibly
  by skipping; failing invisibly by erroring was the same bug wearing a
  different hat.

### Added

- **`tests/Contract/DeviceTabRouteTest.php`** tests the *mechanism*, not the
  names: that the tab bar still builds links with a named route, that core still
  does not register plugin tab routes for us, and that the tab list is still a
  public static array we can append to. Each failure names what moved and what
  to go and read.
- **CI runs weekly on `main`, and on demand.** It ran only on push and pull
  request, so three months with neither meant three months with no CI — which is
  exactly the window in which the systemd check and the PHP pin rotted.
- **A watchdog opens an issue when a scheduled run fails**, and comments on that
  same issue while it stays broken, one per workflow. A cron that goes red where
  nobody looks is the failure this release is mostly about; a schedule without a
  signal would have repeated it.

### Changed

- **The integration job reads the PHP version from the LibreNMS checkout it is
  testing** instead of pinning one. Pinning is how it broke.
- **`golang.org/x/crypto` 0.56.0 → 0.59.0** in the gateway, which is the SSH
  implementation itself.
- GitHub Actions bumps: `setup-python` 7.1.0, `goreleaser-action` 7.3.0,
  `setup-qemu-action` 4.4.0, `setup-buildx-action` 4.4.1, `composer-install` 4.

### Compatibility

WebTerm still requires PHP 8.2+, so it installs on an older LibreNMS. Current
LibreNMS requires 8.4+, so that is the floor that binds in practice. See
[compatibility](docs/reference/compatibility.md).

If you cannot upgrade immediately, the kill switch restores every device page
at once — the tab stops being drawn, so the link is never generated:

```bash
# LibreNMS server, as the librenms user
./lnms webterm:config set enabled false
```

## [1.1.4] - 2026-09-14

v1.1.3 was tagged while CI was red, and the reason is worth writing down because
it will happen again otherwise.

`composer.lock` is deliberately not committed — this is a library, and a library
that ships a lock imposes its dependency choices on the application installing
it. The consequence is that CI resolves dev dependencies fresh on every run,
while a developer's `vendor/` stays pinned by a lock only they have. Static
analysis locally and static analysis in CI were therefore not the same analysis.
`larastan` 3.12 landed between two runs and found something 3.11 did not, so a
commit touching only a changelog and two shell scripts turned CI red, and
`preflight.sh` reported OK on top of it.

### Fixed

- **`webterm:credentials:set` branched on the credential scope twice**, once
  directly and once through `$principal`, which is non-null only for a
  device-scoped credential. Static analysis followed that correlation and
  reported the second test as unreachable — a fair complaint about the shape
  rather than the logic. It is one explicit branch now.

### Added

- **`tools/deps-current-check.sh`**, run by `preflight.sh` before static
  analysis: it fails when `vendor/` does not match a fresh resolve, and names the
  packages that differ. A green preflight sitting on top of a red CI is worse
  than no preflight, because it is trusted.

## [1.1.3] - 2026-09-13

An operator who installed the gateway from a downloaded `.deb` or `.rpm` — which
is what everyone did before 1.1.1, because there was no repository yet — got
nothing from re-running the installer. It saw a package, said "leave the packaged
gateway alone", and left them on a version nothing would ever upgrade.

### Fixed

- **The installer adopts a hand-installed package onto the repository.** A
  package installed from a downloaded file is indistinguishable in the package
  database from one installed from a repository; the only way to tell "managed"
  from "stranded" is whether a repository is actually configured. When one is
  not, the installer now offers to add it and upgrade through it, leaving
  `gateway.env` and `gateway.secret` untouched. Verified from a real 1.0.9 rpm
  install: 1.0.9 to 1.1.3, repository added, secret byte-identical.

- **The plan said "replace the binary" on that path.** Every install that already
  has a gateway has a non-empty previous version, so that branch matched before
  either repository branch — on the one screen where the operator decides whether
  to let the thing run.

## [1.1.2] - 2026-09-10

The documentation described three different installs at once. The quickstart told
you to install the plugin by hand and then, twelve lines later, to run a script
that installs it — on the page that advertises itself as the fast path. An audit
of every page that carries an install instruction found fifty-five problems of
that shape, most of them left behind when an earlier edit rewrote part of a page
and not the rest.

Nothing in the software changed. Everything here is what the software says about
itself.

### Fixed

- **The quickstart no longer installs the plugin twice.** Its sections also ran
  1, 2, 4, 5, 6, 7 — section 3 had been folded into the installer and the
  numbering never caught up — with a collapsed block still offering to explain
  "steps 3 and 4 by hand".

- **`bare-metal.md` had the identical defect**, and it was invisible because the
  consistency check exempts that page by name: step 1 installed the plugin, and
  step 3's own sample output said the helper would install it. It now says which
  to skip, and leads with the one command for readers who do not want the long
  version.

- **The installer's own `--help` said `--version VER   Required.`** That has been
  false since 1.1.1 — it is required only with `--from-tarball`. This is the text
  an operator reads when the docs tell them to `less install.sh`, and it shipped
  verbatim as a release asset. A CI gate was asserting the old contract, which is
  what kept it alive; the gate now checks the real rule and that `--help` does not
  claim otherwise.

- **`upgrading.md` told you to download `webserver.sh`**, which stopped being a
  release asset in 1.1.1 when the installer became self-contained. That `curl`
  404s.

- **Three version-skew claims survived** the purge in 1.1.0 — in
  `librenms-updates.md`, `releasing.md` and `compatibility.md`'s orphaned "Further
  apart" row — and `upgrading.md` contradicted itself twice on one page, telling
  the reader a newer gateway accepts an older plugin thirteen lines below an
  admonition saying they must match exactly. `tools/skew-claim-check.sh` passed
  throughout, because it matched an ASCII `N-1` and every survivor was written
  with a Unicode minus sign.

- **Four published-docs links 404'd**, in the README and in the installer's own
  output. The docs site is versioned with mike, so a deep path needs its version
  segment. `tools/check-docs.php` now rejects any that omit it.

- **What `apt install` prints** named steps the package and the setup helper
  already perform, including granting a group membership the same script grants
  seven lines later. It now points at `librenms-webterm-setup`.

- `SECURITY.md` said fixes were limited to "pre-1.0 development", and the README
  called the project "pre-release, not yet suitable for production" — twelve
  releases and a signed package repository later.

- `tools/install-consistency-check.sh`, written for exactly this class of bug,
  was wired into nothing. It runs in `preflight.sh` now, along with the corrected
  skew check.

## [1.1.1] - 2026-09-10

1.1.0's documented install did not work as written. The release page offered a
single `install.sh` that sources two sibling modules, so an operator who fetched
just that file got a script which skipped the reverse-proxy step and still
reported success.

### Added

- **`install.sh` installs the gateway from the package repository** by default on
  any host with apt or dnf, verifying the repository's signing key against the
  published fingerprint first. Until now the documented install produced a
  tarball gateway that nothing would ever upgrade, on a project that had just
  published a signed repository — so "one command installs WebTerm" and
  "`apt upgrade` keeps it current" are finally the same story.

  `--from-tarball` keeps the previous path for an air-gapped host or one that
  cannot reach the repository. `--version` is required only there: from the
  repository the package manager pins the version and supplies upgrades.

### Fixed

- **The release page now offers one self-contained `install.sh`.** It is
  generated from `packaging/{repository,webserver,install}.sh`, and the generator
  strips the module source-loops rather than leaving them to find nothing —
  because `install.sh` installs the package, which ships its own copy of those
  modules, so the loop loaded the *released* copy and redefined the functions the
  bundle had just supplied.

- **The installer warned `/webterm/ws returned 101000` on a healthy install.**
  curl writes its `-w` output twice on an upgraded connection: `101` for the
  switch, then `000` when the held-open socket hits `--max-time`. No case matched
  the concatenation, so the catch-all fired. It reads the first code now.

- The installer no longer probes for a reverse proxy when told `--webserver none`,
  which warned about a proxy the operator had just declined.

## [1.1.0] - 2026-09-10

WebTerm was administered from a shell. The only page it put inside LibreNMS said
so in as many words — "WebTerm is configured from the command line, not from this
page" — and the terminal itself was a full-page pop-out at `/plugin/WebTerm`,
which lost every scrap of device context and offered no way back. Enabling a
device, granting an operator, storing a credential and reading the audit trail
all required an account on the LibreNMS host.

This release moves administration into the UI and the terminal into the device
page, and scopes credentials so one secret can serve a fleet.

### Added

- **An admin console in LibreNMS**, at `/plugin/webterm/admin`: targets,
  credentials, access (grants and abilities), host keys, sessions, settings and
  audit.

  Access is WebTerm's own `admin` ability, never a core Gate ability — LibreNMS
  registers a `Gate::before` returning true for every ability when the user has
  the admin role, which would hand the console to every LibreNMS admin.
  Unauthorised requests get 404 rather than 403, so the console's existence is
  not confirmed to an account that may not use it.

  Authorization is re-checked on every request rather than inferred from route
  registration. `lnms plugin:enable` runs `route:cache`; `lnms plugin:disable`
  updates a column and nothing else, so a cached route table keeps serving these
  paths after a disable — including the automatic disable LibreNMS performs when
  a hook throws. An operator disabling the plugin to contain an incident must not
  be left with a live grant-writing surface. The read views and the kill switch
  stay reachable when WebTerm is disabled, so nobody can lock themselves out of
  turning it back on; every other write is refused.

- **Credentials can be stored from the console.** This reverses a position
  stated in 1.0.9's own notes, and the reversal is deliberate rather than an
  oversight: requiring shell access to store a secret meant that in practice
  credentials were stored once, by whoever built the install, and never rotated.
  A secret nobody can rotate without a shell is a secret nobody rotates.

  The bar is raised elsewhere instead — the write is rate-limited, audited as
  security-relevant before the local database write, never echoed back into the
  form on a validation error, and carried through `#[\SensitiveParameter]` so it
  cannot surface in a stack trace. Host key pins and policy are still not
  editable from a browser: resetting a pin and switching a target to
  trust-on-first-connect are each defensible alone and together amount to turning
  off SSH host key verification from a web page.

- **The terminal is a device tab.** It opens at `/device/{id}/webterm`, inside
  LibreNMS's own device page, with the header, the device menu and the breadcrumb
  still there. Opening the tab does not open a session: a terminal costs a
  concurrency slot and produces an audit record, so it waits for a deliberate
  click.

- **Credentials have a scope: global, device group, or device.** One secret can
  now serve a fleet. Previously the schema was strictly per-device (`device_id`
  NOT NULL, `unique(device_id, protocol)`), so an estate on one service account
  needed a row — and a command — per device.

  Most specific wins: device, then group, then global. A device in several groups
  resolves to the lowest-numbered group's credential, so the result never depends
  on row order. The order is fixed, not configurable: configurable precedence
  produces an operator who cannot predict which secret a device uses.

- **`webterm:credentials:explain --device=`** ships with it rather than after it.
  Scope buys one command instead of two hundred and costs the ability to know
  what any given device will do; that trade is only acceptable if the answer is
  one command away. It prints every candidate in precedence order, marks the
  winner, and names what it overrode.

- **Enable a whole device group for terminal access.** It materialises one target
  row per member rather than resolving membership at authorization time, so a
  device that joins the group later gains nothing until somebody applies it
  again. A device enabled by hand is left alone, so a group can never quietly
  override a per-device decision, and each row records why it exists.

- **`security.refuse_dynamic_groups`** (default on). A dynamic group's membership
  is a rule LibreNMS recomputes on every poll, so enabling one would let a device
  gain terminal access because discovery re-detected its OS, with nobody deciding
  anything. Refusing that outright was the original behaviour; it is now a
  setting, because an operator who understands the trade may want it. It is their
  fleet.

- **`librenms-webterm-setup`** takes an operator from an installed package to a
  working terminal: it finds LibreNMS and the web server, adds the WebSocket
  proxy to the vhost behind a marked, reversible include, offers the SELinux
  boolean, installs and migrates the plugin, and proves the path end to end
  before it exits. It asks before each decision and every prompt has a flag for
  unattended use. It is shipped in the packages as `/usr/sbin/librenms-webterm-setup`.

- **A package repository** at `packages.adaptivedatanetworks.com`, so `apt
  upgrade` and `dnf upgrade` find new gateway releases. Packages and repository
  metadata are signed with an RSA 4096 key whose fingerprint is published in
  `SECURITY.md`.

- **`webterm:migrate --rollback --step=N`** undoes only the most recent
  migrations instead of every one. Without it, downgrading past a migration was a
  one-way door: the only rollback dropped every `webterm_*` table, audit history
  included.

- **`webterm:doctor` detects a schema newer than the code.** Downgrading past a
  migration leaves the columns changed and nothing pending, so every check that
  looks for outstanding work reports green while credential resolution dies on a
  missing column. Reproduced on MariaDB 11: `ERROR 1054 Unknown column
  'device_id'` on every credential path, with a clean bill of health from doctor.
  It now fails, and names the rollback command.

### Changed

- **`webterm:credentials:list --device=` now lists everything that applies to
  that device**, in the order the resolver uses, with the winner marked. Before
  scopes it could only mean "that device's row", because that was the only kind
  there was. Filtering to device-scoped rows alone would now print an empty table
  for a device that connects perfectly well on a group or global credential,
  which is the exact misreading this command exists to prevent — so it shows the
  candidates instead. Never fewer rows than before, and the same query the
  resolver runs, so the listing cannot disagree with what the device does.

  `webterm:credentials:explain --device=` remains the fuller answer: it names
  what each candidate beat and why.

- `webterm:credentials:set` and `:forget` take `--global` and `--group=` as well
  as `--device=`. Exactly one is required — there is no default, because
  defaulting either way silently does the wrong thing.

- The plugin settings page no longer claims WebTerm cannot be configured from a
  page. It links to the console.

- `docs/security/threat-model.md` states what the console costs. The "stolen
  session cookie" and "XSS in LibreNMS" sections previously rested on step-up
  bounding the damage; step-up gates opening a terminal, not administering the
  plugin, so for an account holding `admin` the worst case is now a persistent
  self-grant rather than one session.

- Development snapshots are versioned from the *next* patch level
  (`1.0.10-SNAPSHOT-<sha>`, not `1.0.9-SNAPSHOT-<sha>`). Now that a package
  repository exists, the old scheme made a dev-channel build sort below the
  release it was ahead of, so `apt upgrade` would quietly move a tester backwards
  onto the last tag.

### Fixed

- **A package upgrade left the gateway stopped and disabled.** Releases up to
  1.0.9 ran `systemctl stop` and `systemctl disable` from their package's
  pre-removal script with no argument guard, and on an upgrade it is the
  *outgoing* package's script that runs — so no newer package could prevent it.
  Measured against the real 1.0.9 artifacts on both formats: a gateway that was
  active and enabled came out inactive and disabled, silently. Upgrading to this
  release restores it, and from here the outgoing package records its own state
  so the next upgrade does not have to infer anything from a version number.

- **The terminal tab rendered without its data.** LibreNMS nests a device tab's
  `data()` under a `data` key, so the view read an always-undefined variable.

- **A protocol mismatch was reported after the click, not before it.** An
  operator opened a terminal, waited, and got a failure that a check at render
  time could have shown as a disabled tab with a reason.

- **The session reconciler was never scheduled**, so nothing reaped abandoned
  sessions; when it was scheduled, its overlap lock defaulted to 24 hours, which
  meant one slow run blocked reaping for a day. It runs in the foreground with a
  five-minute lock.

- **A failed connection attempt cost a concurrency slot.** Enough failed dials
  and an operator was locked out of a device by their own retries.

- **Group grants and group credentials never matched a UI-created group.**

- **A rejected credential was reported as an unreachable device**, sending
  operators to check the network when the password was wrong.

- **The Access tab crashed on `__('device')`**, which returns LibreNMS's whole
  `device` translation array rather than a string.

- **`./validate.php` reported extra migrations**, because a plugin recording
  migrations in core's table is flagged forever. WebTerm keeps its own
  repository table.

- The admin console link was offered to accounts that could not open it, and
  `webterm:doctor` said nothing when the console was unreachable by anyone.

### Upgrading

- Migrations apply themselves when LibreNMS next runs migrations, or immediately
  via `./lnms webterm:migrate`. Existing credentials, grants and targets are
  preserved; the credential table gains a scope and every 1.0.9 row becomes a
  device-scoped credential.

- **Run `php artisan route:clear` after upgrading**, or the console and the
  device tab return 404 from a cached route table.

- Rolling the credential migration back deletes group and global credentials —
  they have nowhere to go in the old schema. Device-scoped rows survive.

- Plugin and gateway must be the same protocol version. Upgrade both, then run
  `./lnms webterm:doctor`.

## [1.0.9] - 2026-09-08

Credentials were write-only. You could store one and then had no way to ask
what was stored, no way to remove it, and no warning when it disagreed with the
login the device actually uses.

### Added

- **`webterm:credentials:list`** — what is stored, for which device, under which
  login, and whether it still decrypts with the current key. No secret is
  printed. It also surfaces two failures that were previously silent: a
  credential whose username disagrees with the target's `principal` (the
  principal is what the SSH session uses; the username was only ever a label,
  and nothing checked they matched), and a row left on a superseded encryption
  key.

- **`webterm:credentials:forget`** — there was no way to delete a stored secret.
  `credentials:set` could only overwrite it, so a password written against the
  wrong device, or left behind after a move to Vault, could be removed only by
  editing the database by hand. It accepts a numeric device id even when the
  device is gone from LibreNMS: nothing links `webterm_credentials` to core's
  `devices` table, so deleting a device orphans its credential, and that row
  still has to be removable.

- Storing and deleting a credential are now audited (`credential.stored`,
  `credential.removed`) and classed security-relevant, so they reach the
  off-box stream before the local database write. Storing a device credential
  previously wrote no audit record at all.

### Fixed

- **`webterm:why` recommended a command that does not exist.** An operator
  blocked by a deny rule was told to run `./lnms webterm:deny --list`; there has
  never been a `webterm:deny`. It now names the real command. A test asserts
  every remediation string refers to a registered command, so this cannot
  return.

- `webterm:credentials:set` now warns when the login it is storing differs from
  the target's principal, and prints the command to fix whichever side is
  wrong.

## [1.0.8] - 2026-09-08

Four defects that between them made a first install impossible to use. All were
found by auditing the paths a new operator walks, not by a bug report.

### Fixed

- **Nobody could open a terminal, on any install.** `ShellAuthorizer` fell back
  to `AlwaysChallengeStepUp` -- a placeholder whose `isSatisfied()` returns
  `false` unconditionally -- because nothing ever bound `StepUpGate`. Step-up
  is required by default, so every session mint denied with `StepUpRequired`
  and no amount of correct configuration helped. `TotpStepUp`, the real
  implementation, had been written but never wired in. The provider now binds
  it.

  Every existing step-up test injected a gate explicitly, so the gate you get
  when you inject nothing -- the one every real install uses -- was the single
  untested path. There is now a test for it.

- **The documented nginx config sent the WebSocket to a 404.** Both the
  quickstart and the reverse-proxy page used
  `proxy_pass http://127.0.0.1:8377;` with no URI component, which makes nginx
  forward the original `/webterm/ws`; the gateway serves `/ws`. The Apache
  block in the same page had it right, as did the nginx block for `/ui/`.

- **The quickstart never proxied the terminal's assets at all.** It documented
  only `/webterm/ws`, with no `/webterm/ui/` location, so the terminal page
  loaded and then rendered LibreNMS's 404 page where the terminal should be.

- **`webterm:doctor` gave a remediation that could not work.** The origin
  allow-list belongs to the gateway (`WEBTERM_ALLOWED_ORIGINS` in its
  environment file), but doctor read `webterm.security.allowed_origins` from
  the plugin's config -- a key nothing else consumes -- and told operators to
  set it with `webterm:config`. Following that advice produced a doctor that
  passed and a gateway that refused every browser connection with 403. Doctor
  now asks the gateway, which reports the count in `/api/v1/hello`.

### Added

- `webterm:doctor` reports step-up state, because the failure is otherwise
  invisible: the button appears, the click authorizes all the way to the last
  gate, and the denial says nothing about TOTP enrolment.

### Compatibility

The gateway gained one field in its `hello` response. A 1.0.7 gateway works
with a 1.0.8 plugin -- doctor says it cannot read the origin count and points
at the environment file instead. Upgrade both to get the check.

## [1.0.7] - 2026-09-08

### Fixed

- **`./validate.php` reported WebTerm's migrations as "extra migrations".**
  LibreNMS validates its schema by diffing the `migrations` table against the
  files in `database/migrations/` and nothing else, with no allow-list and no
  plugin awareness, so every row a plugin records there is flagged forever. The
  warning was cosmetic, but it sits in the same list as genuine schema
  corruption and an operator cannot tell the two apart.

  WebTerm now keeps its migrations in its own repository table,
  `webterm_migrations`, and writes nothing to core's. Because `./lnms migrate`
  can no longer discover them -- and LibreNMS's `daily.sh` runs exactly that on
  every update -- the plugin listens for the end of a core migration run and
  applies its own immediately afterwards. Both `MigrationsEnded` and
  `NoPendingMigrations` are handled: Laravel fires only the latter when core has
  nothing to migrate, which is the common case on a routine update.

  **Upgrading from 1.0.6 or earlier:** run `./lnms webterm:migrate` once to move
  the existing rows out of core's table. It moves bookkeeping only -- no
  migration is re-run and no schema changes. It also happens automatically the
  next time `./lnms migrate` runs.

- The nightly LibreNMS integration job had started failing before it installed
  anything: core now refuses to run `artisan` as any user but its configured
  one, and `composer install` reaches `artisan` through `post-autoload-dump`.

### Added

- `webterm:migrate`, with `--status`, `--pretend` and `--rollback`. Uninstall
  now uses `./lnms webterm:migrate --rollback`, which drops every `webterm_*`
  table including the migration repository, instead of core's
  `migrate:rollback --path=...`.
- `webterm:doctor` checks schema state, separating migrations that have not run
  -- a real fault -- from rows left in core's table, which is only cosmetic.
- A [validate.php warnings](https://adaptivedatanetworks.github.io/librenms-webterm/install/validate-warnings/)
  page documenting both warnings a Composer plugin can produce. The second one,
  `composer.json` and `composer.lock` showing as modified, is an upstream bug:
  core deliberately exempts exactly that case, but reads `composer.plugins.json`
  by a relative path, so the exemption only applies when the working directory
  is the LibreNMS root -- true for the CLI, false under php-fpm.

## [1.0.6] - 2026-09-07

### Fixed

- **Installing the plugin broke every LibreNMS device page.** The
  `DeviceOverviewHook` returned `[view, data]` -- the shape `MenuEntryHook`
  uses -- where LibreNMS's own `device/tabs/overview.blade.php` renders the
  result with `{{ $pluginView }}`. That threw
  `htmlspecialchars(): Argument #1 must be of type string, array given` inside
  core's template and produced "Whoops, looks like something went wrong" on
  every device, for every user, whether or not WebTerm was configured.

  `Support\Guard` could not catch it: the failure happens in LibreNMS's view
  after the hook has already returned. The hook now returns an `Htmlable`, and
  a regression test performs the same `e()` call core's template does.

  Present since 1.0.0. If you installed any earlier release, upgrade.

## [1.0.5] - 2026-09-07

Found during a real installation on PHP 8.5.

### Fixed

- Removed a `curl_close()` call. It has done nothing since PHP 8.0 and is
  deprecated from 8.5, so it printed a deprecation notice into command output
  and error logs on a current LibreNMS.

### Changed

- The test suite now fails on deprecations raised by this package. Two layers
  were hiding them: Testbench lowers `error_reporting` to mask `E_DEPRECATED`,
  and Laravel's exception handler routes deprecations to a log channel rather
  than raising them, so `failOnDeprecation` never saw one. A scoped handler
  now raises deprecations originating in `src/`, and vendor deprecations are
  deliberately left alone.
- CI tests PHP 8.5 in addition to 8.2-8.4. The deprecation above reached a user
  because the matrix stopped at 8.4 while LibreNMS runs on 8.5.
- `webterm:doctor` prints the plugin and PHP versions in its header.

## [1.0.4] - 2026-09-07

Found during a real first installation.

### Fixed

- **`webterm:doctor` gave dangerous advice when the shared secret existed but
  could not be read.** It reported the same failure for a missing file and an
  unreadable one, and suggested `librenms-webterm-gw init` -- which on a
  working install would replace a secret the gateway is already using and break
  every session mint. The two cases are now distinct, and the unreadable case
  explicitly says not to regenerate, naming the actual user, path and commands.

### Changed

- `install.sh` and the deb/rpm postinstall now add the LibreNMS account to the
  `librenms-webterm` group themselves, instead of telling the operator to
  "give LibreNMS read access" without saying how. `install.sh` takes
  `--librenms-user` for installations that run under a different account, and
  says plainly that php-fpm must be restarted and a fresh shell started, since
  group membership does not reach running processes.

## [1.0.3] - 2026-09-07

### Fixed

- **`webterm:config set` had no effect on the running application.** Settings
  were written to `webterm_config` and applied to the CLI process, but nothing
  ever read the table back, so the next web request fell back to the config
  file. An administrator running `webterm:config set enabled true` would see
  the command succeed, and every route would still return 403 with the plugin
  reporting itself switched off. This blocked the documented setup at its first
  step.

  Runtime settings are now applied during boot, before anything consults them.
  Loading tolerates a database that is absent, unmigrated or unreachable, since
  it runs on every request -- including during `lnms plugin:add`, before the
  migrations exist.

- Stored settings are converted to the type the config declares. Previously a
  value would have arrived as a string, and the string `"false"` is truthy --
  so a kill switch set to `false` would have read as ON.

## [1.0.2] - 2026-09-07

Packaging fixes. **The plugin code is unchanged** from 1.0.0.

### Fixed

- `install.sh` is now a release asset. The documentation tells operators to
  download it, read it, then run it -- but it existed only inside the release
  tarballs, so the documented `curl` 404'd. Being inside the tarball also
  defeats the purpose: you cannot read an installer before downloading the
  thing it installs.
- The release tarball now contains `gateway.env.example`. It did not, and
  `install.sh` skipped copying it silently, leaving operators with a gateway
  that starts, refuses every browser connection because no origin is
  allow-listed, and provides no config file to edit. `install.sh` now fails
  loudly if the file is missing.

### Added

- Migrations are tested against MariaDB 10.6, MariaDB 11 and MySQL 8.0 in CI.
  The unit suite runs on SQLite, which cannot exercise the reason the schema is
  written as it is: on MariaDB below 10.10 the first non-nullable TIMESTAMP
  silently acquires `ON UPDATE CURRENT_TIMESTAMP`, which would rewrite ticket
  and audit rows. Verified that no column acquires it and that rollback is
  clean.
- `tools/verify-release.php` asserts every asset the documentation names is
  actually published.

## [1.0.1] - 2026-09-07

Release engineering only. **The plugin code is byte-identical to 1.0.0** --
`src/`, `config/`, `database/`, `routes/` and `resources/` are unchanged.

### Fixed

- The release workflow now builds successfully. GoReleaser ran with
  `workdir: gateway` while every path in its config was root-relative, and the
  build-provenance step pointed at the old `dist/` location. Neither could be
  caught by CI, which never runs the release workflow -- it only runs on a tag.
- Packagist's `1.0.0` records commit `46346ae`, which is not the commit the
  `v1.0.0` tag or the release binaries were built from. Packagist had already
  published the first tag; stable versions are immutable, so the corrected
  re-tag could not update it. 1.0.1 makes Packagist, the git tag and the
  attested artifacts reference one commit.

### Added

- `tools/verify-release.php`, which checks that git, Packagist, the GitHub
  release and the provenance attestation all agree on the same commit. The
  check that should have caught the above was itself wrong: it compared
  against `1.0.0` while Packagist keys the version `v1.0.0`, so it reported
  success on a mismatch.

## [1.0.0] - 2026-09-07

### Added

**In-browser SSH terminals** for LibreNMS devices, opened from the device page.

**Two credential drivers.**
- `database` — encrypted at rest with a key derived from `APP_KEY` (or a dedicated `WEBTERM_CREDENTIAL_KEY`), with per-row key ids and a resumable `webterm:credentials:rekey` so rotating `APP_KEY` does not destroy your credentials.
- `vault` — HashiCorp Vault, with the SSH secrets engine issuing 30-minute signed certificates (nothing reusable is stored anywhere) or KV v2 for devices that cannot use certificates. Vault Agent and AppRole authentication; Enterprise namespaces supported.

**Authorization that is narrower than LibreNMS's own.** Being an administrator grants no terminal access. Abilities plus allow/deny grants over users, roles, devices and static device groups, with deny always winning and limits intersecting rather than widening. A property test asserts shell access is always a strict subset of device visibility.

**TOTP step-up authentication** at connect time, reusing the enrolment LibreNMS already holds, with a rolling grace, an absolute cap and single-use enforcement per TOTP step. Deliberately independent of LibreNMS's login two-factor session flag.

**SSH host key pinning**, verified before any authentication method is offered. Trust-on-first-use is available but refused for reusable secrets.

**An audit trail** written off-box before the database for security-relevant events, mirrored into LibreNMS's own eventlog, append-only, with all text sanitised of terminal escape sequences.

**A Go gateway** shipped as a static binary, deb, rpm and distroless container, with build provenance attestation. It holds no database credentials, no Vault token and no LibreNMS session, and never calls back into LibreNMS.

**Ten CLI commands**, including `webterm:doctor` and `webterm:why`, which run the real code paths and print the command that fixes what they find.

**38 pages of documentation**, including a complete Vault worked example and an honest threat model.

### Security

Defaults are closed. A fresh install cannot open a terminal to anything until an administrator enables the plugin, allow-lists an origin, enables a target, pins a host key and issues a grant.

### Deliberately not included

Session recording, RDP/VNC, just-in-time access approvals, break-glass credentials and cryptographic operator attribution. Each is discussed in the documentation rather than left as an unexplained gap.

[1.0.9]: https://github.com/AdaptiveDataNetworks/librenms-webterm/releases/tag/v1.0.9
[1.0.8]: https://github.com/AdaptiveDataNetworks/librenms-webterm/releases/tag/v1.0.8
[1.0.7]: https://github.com/AdaptiveDataNetworks/librenms-webterm/releases/tag/v1.0.7
[1.0.6]: https://github.com/AdaptiveDataNetworks/librenms-webterm/releases/tag/v1.0.6
[1.0.5]: https://github.com/AdaptiveDataNetworks/librenms-webterm/releases/tag/v1.0.5
[1.0.4]: https://github.com/AdaptiveDataNetworks/librenms-webterm/releases/tag/v1.0.4
[1.0.3]: https://github.com/AdaptiveDataNetworks/librenms-webterm/releases/tag/v1.0.3
[1.0.2]: https://github.com/AdaptiveDataNetworks/librenms-webterm/releases/tag/v1.0.2
[1.0.1]: https://github.com/AdaptiveDataNetworks/librenms-webterm/releases/tag/v1.0.1
[1.0.0]: https://github.com/AdaptiveDataNetworks/librenms-webterm/releases/tag/v1.0.0
