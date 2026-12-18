# Worktree WordPress environments

Each checkout has its own wp-env stack, development database, test database,
uploads, and ports. Sensei is mounted from that checkout at
`wp-content/plugins/sensei`. Multiple sessions in the same checkout share that
environment; use separate worktrees for independent development and testing.

Use Node from `.nvmrc` and start Docker Desktop. In each new checkout or worktree,
install dependencies and build Sensei's JavaScript and CSS before opening the site:

```sh
npm ci
npm run build:assets
make up
make env-status
make wp CMD="plugin list"
make test-php-filter FILTER="Sensei_Quiz_Test"
npm run test:e2e -- tests/e2e-playwright/specs/your-test.spec.ts
make down
```

Build assets in each new worktree; `make up` does not build them. Run
`npm run build:assets` again after frontend changes, or use `npm run start` to
rebuild automatically while developing.

New environments have a persisted 32-character random ID. Legacy 16-character
IDs remain valid and are never renamed. Older helpers ignore the new record
format; use the updated helper to manage new environments. Private registry storage has its own
identity file, and each Git worktree has an instance marker in its Git metadata.
Moving the registry or using `git worktree move` keeps the environment ID, ports,
and data. A newly created worktree gets a different identity even if Git reuses
an old metadata directory. Run `make up` after a worktree move to refresh mounts.

Existing environments keep their IDs, Docker names, volumes and databases. Normal
use upgrades an unambiguous existing checkout's ownership record without changing
its data. To upgrade legacy records explicitly, including environments whose
checkouts no longer exist, run:

```sh
node scripts/sensei-env.cjs migrate
# If legacy private storage has already moved, supply its original absolute path:
SENSEI_ENV_HOME=/new/private/path node scripts/sensei-env.cjs migrate --from /old/private/path
```

Migration validates the original path-derived IDs before adding stable ownership
metadata. It never starts or destroys containers. Changed or ambiguous checkout
ownership fails instead of attaching the environment to a different worktree.
Move the entire private registry, including its `registry-id` file; copying it is
not a way to create an independent environment. Existing Docker bind mounts still
need their original paths or a deliberate mount refresh after storage moves.

New primary environments use the canonical Docker project `sensei-lms`. New linked
worktree projects include a readable label and the unchanged stable ID, such as
`sensei-dev-fix-module-order-1e3c7edc71e2574208123456789abcde`. Linked worktrees use their branch
name, or their folder name when detached. For automatically generated numeric
worktree folders, the fallback label is `worktree`.
Names are normalized to lowercase letters, digits, and hyphens and limited to 32
characters. The ID keeps environments with the same label distinct.

Choose an optional label when first creating a linked-worktree environment
(the primary Docker project remains `sensei-lms`):

```sh
make up NAME=fix-module-order
# Equivalent:
npm run wp-env -- start --name fix-module-order
```

The label is saved once; switching branches or moving a worktree does not rename
its Docker resources or build directory. Subsequent commands need no name setting.
A conflicting `--name` fails rather than creating another environment. Existing
environments keep their original project names and config locations; choosing a
new name requires explicitly recreating the environment.

Generated wp-env configuration lives in `config/<label>/` within the environment's
storage, giving build paths such as `wp-env-fix-module-order-<cache-hash>/CLI.Dockerfile`.
The extra wp-env cache hash remains for uniqueness, but the build path no longer
uses an opaque environment ID as its project label. `make env-list` shows both the
Docker project name and the stable ID.

Local sites use separate hostnames for development and tests:
`http://sensei-<id>.localhost:<port>` and
`http://sensei-tests-<id>.localhost:<port>`. Browsers resolve `.localhost` locally;
no hosts-file edits are needed. Cookies are shared across ports on one hostname,
so using different ports on `localhost` can accumulate enough cookies to make
Apache reject login stylesheets and scripts with HTTP 400.

Use the URLs from `make env-status`. New and cloned sites use these hostnames
from the start. Startup does not replace stored URLs in existing databases.

Before starting a new stack, `make env-prepare` emits its exact saved ID, project,
private environment home, ports and URLs as JSON. It reserves or reuses registry
ownership without starting services or initializing a database. Record this
identity in Workbench or the review registry before provisioning. Repeat prepare
to recover the same assignment after an interruption; it does not create another
environment. Source discovery may inspect existing Docker metadata.


Run `make env-url-status` to compare the selected database's stored URLs with
WordPress's effective URLs. Run `make env-check` before browser login; it also
checks login redirects without sending browser cookies and refuses another
origin. Both commands are read-only. Use `node scripts/sensei-env.cjs url-check
--tests` for the separate test site.

For an older site's URL migration, preview the selected development database:

```sh
node scripts/sensei-env.cjs url-migrate --old-url OLD_URL
```

After reviewing the preview, explicitly apply with a new backup path outside the
web root:

```sh
node scripts/sensei-env.cjs url-migrate --old-url OLD_URL --apply --backup /sensei-private/before-hostname.sql
```

The apply command refuses an existing backup, exports the selected database
before changing it, and uses WP-CLI's serialized-data-aware replacement. Add
`--tests` to both commands for the independent test database, using a backup
filename beneath `/sensei-tests-private/`. Startup never runs this migration. Existing browser cookies
are separate from Docker data; do not clear all localhost cookies or unrelated
browser sessions as part of environment teardown.

Before reusing an existing site created with a `localhost` URL, back up its database
and replace the former URL with the new URL from `make env-status`. Use WP-CLI
inside wp-env so serialized values are updated safely:

```sh
make wp CMD="db export /sensei-private/before-hostname-change.sql"
make wp CMD="search-replace OLD_URL NEW_URL --all-tables-with-prefix --precise --skip-columns=guid --dry-run"
# Review the dry run, then repeat without --dry-run.
```

Replace `OLD_URL` and `NEW_URL` with the site's actual URLs. Repeat for the separate
test database using `npm run wp-env -- run tests-cli wp`, saving its backup outside
the web root. Alternatively, preserve any needed data and recreate the environment
with `make destroy` followed by `make up`. Log in again at the new hostname;
accounts and passwords are retained by URL replacement. CI continues to use `localhost`.

Startup prints the development and test URLs. Newly allocated local ports start at
9000 and are reserved across managed environments, including stopped ones. An
adopted primary keeps its existing ports, such as 8888/8889. CI starts at 8888/8889
and ignores private settings. Saved ports are reused; a conflict fails rather
than silently changing URLs.

Newly initialized development sites use `admin` / `password`, unless a private
password is set. An adopted primary retains its existing accounts and passwords.
The test database is separate: development data is never cloned into it, and
automated tests supply their own fixtures.

## Automatic cloning

The first startup installs missing PHP dependencies. A new linked-worktree
environment copies development data from a running source without requiring
configuration. Default source selection is:

1. An existing `sensei-lms` Docker Compose environment takes precedence.
2. If it is absent, linked worktrees use their repository's managed primary
   checkout environment, identified through Git's shared metadata.
3. If neither exists, the environment starts with a fresh site. The primary
   checkout never automatically clones itself.

For a new contributor, run `make up` in the primary checkout and add development
content there. Keep it running, then run `make up` in a linked worktree: the
worktree automatically copies the primary environment's database and uploads.
There is no extra registration step or source setting. The existing `sensei-lms`
project must belong to the primary checkout being started.

An existing selected source must be initialized and running. A stopped,
incomplete, or unreadable source fails rather than silently producing an empty
copy; start or finish setting up that source, or use `NO_CLONE=1 make up` to start
fresh. CI always starts fresh.

Cloning only reads the source: it never starts, stops, reconfigures, or cleans it.
Config and database commands avoid loading source WordPress hooks. Running
`make up` in the primary checkout adopts its existing `sensei-lms` project, keeping
the database volumes and ports. It preserves uploads and installed plugins in
persistent storage, retains the current local WordPress and Course directories,
and skips cloning and account initialization. Existing passwords and content
remain in place. Adoption refuses resources belonging to another checkout.
The retained WordPress and Course directories remain in use; do not delete their
original wp-env cache directory. Explicit `WP=` overrides can later select a
different WordPress version. Linked worktrees continue to use isolated
environments.

SQL streams directly between the source and target containers. Both process exit
codes are checked; no temporary SQL dump is created. URLs are replaced on the
target, and uploads are copied into the target's own storage. Cloning supports
single-site WordPress with the standard uploads directory; multisite is rejected.
Only Sensei is activated on first initialization; other plugins' data remains in
the database. Source plugin files are not copied.

Each checkout has one environment. Install and activate additional plugins
in the worktrees that need them, using the admin or `make wp CMD="..."`. Plugins
installed in one environment do not add overhead to another. Automated tests use
a separate database and may require their own integration setup and fixtures.

Installed plugins have separate persistent directories for development and tests.
Sensei remains mounted live from the worktree. WordPress core downloads can be
replaced without deleting these plugin files or their database activation state.
The development database configuration template lives outside downloaded core, and
the cloned table prefix is saved in the environment's state.

Later starts preserve data and do not clone again. `make up WP=min PHP=8.3`
uses the minimum WordPress version declared in `sensei-lms.php`. The environment
remembers the selection and reads the header on each start. You can also specify
an explicit WordPress version or use `WP=latest` for current WordPress.
`npm run wp-env -- start --update` refreshes wp-env sources.

## Clone from another environment

Choose an existing environment when you want to reproduce an issue using its
courses, users, and plugin settings instead of the default development data:

```sh
make env-list
make up CLONE_FROM=0123456789abcdef
# Equivalent CLI forms:
npm run wp-env -- start --clone-from 0123456789abcdef
npm run wp-env -- start --clone-from=0123456789abcdef
```

Use the environment ID printed by `env-list`, the full Docker project
name shown by `env-list`, or `sensei-lms`. The selected source must be initialized
and running. A missing, stopped, unknown, or unreadable explicit source fails;
the tool never starts or modifies it. An environment cannot clone itself. Source selection is
saved for initialization retries, which resolve the current source container ID.

The selected source supplies both the database and uploads. Plugin files are not
copied: install any additional plugins separately in the target. Their database
settings come from the selected source. Only Sensei is activated during
initialization; activate the installed integration plugins afterward.

For example, if an issue occurs with a particular set of courses and lessons,
keep the environment that reproduces it running. Create a worktree for the fix
and use that environment's ID as `CLONE_FROM`. The copy has independent data and
uploads, so you can test changes without altering the reproduction environment.
Keep the source environment's worktree until you no longer need it.

Cloning only initializes new environments. Passing `--clone-from` to an already
initialized environment prints a skip message and preserves its data. To choose
a different source, explicitly destroy and recreate the target environment.

To initialize a new environment without cloning, use either:

```sh
NO_CLONE=1 make up
npm run wp-env -- start --no-clone
```

These flags do not erase an initialized environment or bypass primary adoption.

An explicit `--clone-from` takes precedence over `--no-clone` or `NO_CLONE=1`.
CI disables cloning.

## Optional private settings

State lives in `~/.local/share/sensei-dev`, outside worktrees. Override this with an
absolute `SENSEI_ENV_HOME` if needed; keep it consistent across commands, since
a separate private registry creates separate linked-worktree environments. The canonical
primary project remains `sensei-lms` and cannot be shared across registries. The directory contains
private settings, ownership records, generated configurations, runtime files,
and uploads.

An optional `settings.json` can set `adminPassword` for first initialization or an
absolute `theme` directory named `course`. Omit these settings for normal use.
Course is downloaded from WordPress.org by default; an adopted primary keeps its
existing local Course directory unless a private theme setting overrides it.
Changing `adminPassword` does not reset accounts on later starts or on adoption.

For new environments, initialization replaces source URLs using
serialization-aware search/replace,
activates Sensei and Course, and creates or updates the local administrator.
Other users and content remain in the copy. Mail is intercepted on development
sites, and automatic WP-Cron and Action Scheduler async dispatch are disabled.
Run specific scheduled work explicitly when testing it. The guard does not apply
to automated test instances.

After an interrupted initialization, fix the reported problem and run
`make env-retry`. This repeats initialization, copying the source again if one was selected and
replacing incomplete development data. Otherwise use `make destroy` and `make up`. Development data is never
imported into the test database. Only `clean tests` and `reset tests` are accepted
through the wrapper; recreate the environment for a fresh development copy.

## Cleanup

```sh
make env-list
make down
make destroy
make env-prune
make env-prune APPLY=1 IDS=0123456789abcdef,fedcba9876543210
# Remove one verified, unused environment even if its checkout is gone:
node scripts/sensei-env.cjs destroy --id 0123456789abcdef
```

Exact-ID destruction uses the selected private registry and does not need the
source checkout. It rejects primary environments. Confirm completion, ownership
and lack of current users before invoking it; it removes that environment's data,
even if its containers are running. It never removes Git worktrees or chats.
Destroying and recreating an environment allocates a fresh ID, so historical
claims cannot accidentally own its replacement.

`down` stops the current worktree's environment while retaining data. `destroy`
removes its containers, volumes, runtime files, and uploads. Unrelated private files,
shared Docker images, and other projects remain intact. External WordPress and
theme directories retained during adoption are not removed. In a linked worktree,
cleanup leaves `sensei-lms` intact. In the primary checkout, `make destroy` explicitly
deletes `sensei-lms` and its databases and uploads; use `make down` to retain them.
Orphan pruning never selects the primary checkout.

Prefer destroying environments before removing or archiving their worktree. If the
checkout disappears first, run `env-prune` from another checkout. It previews
orphans and requires explicit IDs to remove them. Missing directories still
registered with Git are preserved; resolve that registration with Git first. If
the repository itself is unavailable, cleanup conservatively preserves its data.

There is no deletion based on age. Worktree `node_modules` and `vendor` directories
belong to the checkout; removing it reclaims them. Images remain cached.
Lifecycle locks contain process IDs. After an abrupt termination, verify that the
process is gone before removing a stale lock. Failed cleanup retains ownership
records so it can be retried.

## Tooling tests

`npm run test:env` runs focused Node tests without Docker or private fixtures.
Verify Docker isolation using disposable containers, including source reads,
independent target changes, restart persistence, and cleanup. Never reset or
modify the source environment as part of verification.
