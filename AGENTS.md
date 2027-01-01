# AGENTS.md - PCon (PHP Console)

Guidance for automated coding agents (including Google Jules) working in `chrisputnam9/pcon`.

## Overview

PCon is a PHP CLI framework and packager used to build single-file PHP console tools (`pacli`, `pcucli`, `pssh`, `pgh`, `quicknote`).

Key paths:
- `pcon` - unpackaged CLI entry point
- `src/console_abstract.php` - core `Console_Abstract` base class (config, IO, livefilter, packaging hooks, curl/cache helpers)
- `src/pcon.php` - `PCon` CLI commands (`create`, `package`, `test_colors`) and `VERSION` constant
- `src/lib/` - shared classes (`Command`, `Command_Visual`, `Command_Visual_List`, `CONSOLE_COLORS`) and vendored `HJSON` / `Parsedown`
- `src/pkg/` - templates used by `pcon create` and `pcon package`
- `test/unit.php` - non-interactive PHP unit tests (strict `E_ALL` + deprecation handler)
- `test/ci.sh` - non-interactive, sudo-free CI runner (PHP lint, unit tests, create + package + run smoke test)
- `test/full.sh` - interactive local release test script (uses `sudo` and `/usr/local/bin`; do NOT run in CI or Jules)

## Environment Setup (Google Jules)

PHP is not preinstalled in default Jules Ubuntu VMs. Configure this Environment Setup Script in Jules repository settings (Jules snapshots the VM after the first run):

```bash
sudo apt-get update
sudo apt-get install -y php-cli php-mbstring php-xml php-curl
php -v
```

## Required Checks Before Finishing

Run the full non-interactive CI suite and confirm exit code `0` with zero PHP warnings or deprecations:

```bash
bash ./test/ci.sh
```

To run only the unit tests:

```bash
php -d error_reporting=-1 -d display_errors=1 test/unit.php
```

To lint a single PHP file with strict PHP 8.4 deprecation checks:

```bash
php -d error_reporting=-1 -d display_errors=1 -l <file>
```

## Coding Standards

- Support PHP 8.2, 8.3, and 8.4 (target `testVersion` `8.0-8.4` in `phpcs.xml`).
- Always use explicit nullable parameter types (`?string $x = null`, never `string $x = null`).
- Declare all class properties explicitly (avoid PHP 8.2+ dynamic property deprecations).
- Leave closing `?>` tags at the bottom of `src/` files where marked `// Note: leave the end tag for packaging` - `pcon package` concatenates source files directly.
- Follow existing DocBlock conventions (`phpcs.xml` uses PSR-12 + Squiz.Commenting). Do not reformat unrelated lines.

## Guardrails

- Do **not** modify `.github/workflows/`, `LICENSE`, or `README-RELEASE-STEPS.md` unless explicitly requested in the issue.
- Do **not** add external runtime dependencies (PCon tools are packaged into standalone PHP scripts with zero Composer runtime dependencies).
- Do **not** run `sudo` commands or modify `/usr/local/bin` during automated test runs; use `test/ci.sh` and temporary directories.
- Keep PRs small and focused on one issue.
- Add or update tests in `test/unit.php` (or `test/ci.sh`) covering every bugfix or behavior change.
- Never commit secrets, `.env` files, or personal config files.
