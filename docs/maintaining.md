# Maintaining Sitewire

## Main parts

| Folder / file | What it does |
|---|---|
| `sitewire.php` | Plugin header, loads everything. |
| `includes/class-mcp-server.php` | Creates the two MCP servers with the MCP Adapter: `/wp-json/sitewire/mcp` (3 gateway tools) and `/wp-json/sitewire/mcp/tools` (one tool per Sitewire ability, names without the `sitewire-` prefix). |
| `includes/oauth/` | OAuth 2.1: discovery (`/.well-known/...`), client registration, consent screen, tokens, Bearer sign-in. |
| `includes/abilities/` | One file per ability group. `class-registry.php` registers them with the Abilities API. |
| `includes/class-path-guard.php` | Decides which files can be read or written. |
| `includes/class-sandbox.php` | The PHP sandbox and crash recovery. |
| `includes/class-audit-log.php`, `class-rate-limiter.php` | Activity log and rate limits. |
| `includes/admin/` | Settings → Sitewire page. |
| `tests/` | End-to-end test (`run-e2e.sh` + `e2e.py`). |

## Updating the MCP Adapter

The adapter is still before 1.0, so updates can change things.

```bash
composer update wordpress/mcp-adapter --with-dependencies
composer lint && composer phpcs
bash tests/run-e2e.sh && SITEWIRE_CODE=1 bash tests/run-e2e.sh
```

Read the adapter's changelog first. Things to watch: the `create_server()` arguments, the names of the three meta tools (`mcp-adapter/discover-abilities`, `get-ability-info`, `execute-ability`), and how it reads `meta.mcp.public`. If the adapter becomes a plugin on WordPress.org, consider using `Requires Plugins: mcp-adapter` instead of bundling it.

## Testing a new WordPress version

The e2e test downloads the latest WordPress each run. To test a specific version, edit `tests/run-e2e.sh` and change `wp core download` to `wp core download --version=7.2-RC1`. When it passes, update `Tested up to:` in `readme.txt`.

## Adding a new ability

1. Add it to the `definitions()` array of the right group class in `includes/abilities/` (or make a new group class and add it to `Registry::GROUPS` and `Settings::DEFAULT_GROUPS`).
2. Give it a clear `description`, an `input` schema, `readonly` / `destructive` flags, and a `permission` check using `self::can( 'capability' )`.
3. Destructive abilities get a `dry_run` option automatically. Use `self::is_dry_run()` and `self::dry_run()`.
4. Keep database writes small (one row at a time). Some shared hosts drop the connection on large writes.
5. Add a check to `tests/e2e.py`. New abilities appear on the tools address automatically.

## Client compatibility

`tests/e2e.py` also signs in the way ChatGPT does (dynamic registration with its fixed redirect address; with `SITEWIRE_CIMD=1` also its real client metadata document from `https://chatgpt.com/oauth/client.json`, which needs internet; set `SITEWIRE_OFFLINE=1` to skip that) and the way Codex does (`http://127.0.0.1/callback` registered without a port). If OpenAI or Anthropic change their sign-in, check their docs first:

- ChatGPT: <https://developers.openai.com/plugins/build/auth>
- Codex: <https://developers.openai.com/codex/mcp>
- MCP authorization spec: <https://modelcontextprotocol.io/specification>

## CI

`.github/workflows/ci.yml` runs on every push and pull request:

- PHP syntax check on PHP 7.4, 8.1, 8.3 and 8.4.
- PHPCS with the WordPress Coding Standards (rules in `phpcs.xml.dist`).
- The end-to-end test, with "Run PHP code" off and on, and the content-only WordPress.org build (`SITEWIRE_WPORG=1`).

## Security reports

Add a `SECURITY.md` with a private contact (or turn on GitHub's private vulnerability reporting) before you announce the plugin. Fix security issues in a PATCH release and mention them in the changelog after the release is out.
