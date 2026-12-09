<p align="center">
  <img src="brand/logo-512.png" width="120" height="120" alt="Sitewire logo">
</p>

<h1 align="center">Sitewire</h1>

<p align="center"><b>Connect Claude, ChatGPT and Codex to your WordPress site.</b><br>
A free WordPress MCP server with OAuth sign-in, by <a href="https://smartleading.net/">Smart Leading Solutions LLC</a>.</p>

<p align="center">
  <a href="https://github.com/smartseoplugin/sitewire/releases/latest"><img alt="Latest release" src="https://img.shields.io/github/v/release/smartseoplugin/sitewire?label=download"></a>
  <img alt="WordPress 6.9+" src="https://img.shields.io/badge/WordPress-6.9%2B-21759b">
  <img alt="PHP 7.4+" src="https://img.shields.io/badge/PHP-7.4%2B-777bb4">
  <img alt="License GPL-2.0-or-later" src="https://img.shields.io/badge/license-GPL--2.0--or--later-blue">
</p>

Sitewire turns a WordPress site into an **MCP server**, so AI assistants like **Claude**, **ChatGPT** and **Codex** can read and manage the site for you.

- Two addresses (MCP Streamable HTTP), same abilities and sign-in:
  - `https://YOUR-SITE/wp-json/sitewire/mcp`: 3 gateway tools. Best for **Claude** and **Claude Code**.
  - `https://YOUR-SITE/wp-json/sitewire/mcp/tools`: every ability as its own tool, with read-only hints. Best for **ChatGPT** and **Codex**.
- Sign-in with **OAuth 2.1** (PKCE, dynamic client registration, and client metadata documents if you switch them on). Works with Claude's "Add custom connector", `claude mcp add`, ChatGPT's "Add custom MCP server" and `codex mcp login`.
- Or use a WordPress **Application Password**.
- Built on the core **Abilities API** (WordPress 6.9+) and the official [WordPress MCP Adapter](https://github.com/WordPress/mcp-adapter).
- Safe defaults: risky groups are off, capability checks on every action, dry runs, rate limits, an activity log and a crash-safe PHP sandbox.

Requirements: WordPress 6.9 or newer, PHP 7.4 or newer, pretty permalinks. Claude and ChatGPT also need the site on HTTPS.

## Install

1. Download `sitewire-X.Y.Z.zip` from the [Releases](../../releases) page. (Use the release ZIP, not GitHub's "Source code" ZIP: the release ZIP includes the `vendor/` folder.)
2. In WordPress: **Plugins → Add New → Upload Plugin**, choose the ZIP, then **Activate**.
3. Go to **Settings → Sitewire**. The **Connect** tab shows your MCP address and checks that everything is ready.

## Connect

**Which address?** Both give the same abilities.

| App | Address |
|---|---|
| Claude (claude.ai, Desktop, mobile), Claude Code | `https://YOUR-SITE/wp-json/sitewire/mcp` |
| ChatGPT, Codex | `https://YOUR-SITE/wp-json/sitewire/mcp/tools` |

The main address shows 3 tools (discover, get info, run), so the tool list stays short. The tools address shows each ability as its own tool (`list-posts`, `update-post`, ...), marked read-only or not. ChatGPT asks you to confirm every tool that is not read-only, so with the tools address it only asks before real changes.

### Claude (claude.ai and Claude Desktop)

1. In Claude, open **Settings → Connectors → Add custom connector**.
2. Name: anything, for example "My site". URL: `https://YOUR-SITE/wp-json/sitewire/mcp`.
3. Click **Connect**. A window opens on your site. Log in to WordPress if asked, then click **Approve**.

Claude Desktop uses the same connectors as claude.ai, so you only add it once. On Team and Enterprise plans, an owner may need to add the connector for the organization first.

### Claude Code (CLI)

```bash
claude mcp add --transport http sitewire https://YOUR-SITE/wp-json/sitewire/mcp
```

Then start `claude`, type `/mcp`, choose **sitewire** and **Authenticate**. Your browser opens; log in and click **Approve**.

### ChatGPT

Use ChatGPT on the web (chatgpt.com) to add it.

1. Open [chatgpt.com/plugins](https://chatgpt.com/plugins), click **+** and choose **Add custom MCP server**.
2. Give it a name. As **Server URL**, paste `https://YOUR-SITE/wp-json/sitewire/mcp/tools`.
3. Choose **OAuth** for authentication. Leave the client ID and secret empty: ChatGPT registers itself with your site.
4. Accept the risk warning and click **Create as a plugin**. Log in to WordPress when asked and click **Approve**.
5. In a chat, type **@** and pick your site.

If you don't see the **+** button, turn on **Developer mode** in ChatGPT settings (Apps → Advanced settings). On Business and Enterprise plans, a workspace admin may need to allow custom MCP servers first. ChatGPT's menus change often; see [OpenAI's guide](https://developers.openai.com/api/docs/guides/custom-mcp-server) for the latest steps.

### Codex (CLI, app and IDE extension)

```bash
codex mcp add sitewire --url https://YOUR-SITE/wp-json/sitewire/mcp/tools
```

```bash
codex mcp login sitewire
```

The second command opens your browser: log in to WordPress and click **Approve**. The Codex app and the IDE extension read the same settings file (`~/.codex/config.toml`), so this sets up all of them. Type `/mcp` in Codex to check the connection.

### Application Password (any MCP client)

1. In WordPress, go to **Users → Profile → Application Passwords**, type a name and click **Add New Application Password**.
2. Make the header value: `Basic ` + base64 of `username:application-password`.
   ```bash
   printf 'admin:xxxx xxxx xxxx xxxx xxxx xxxx' | base64
   ```
3. Send it as the `Authorization` header. For Claude Code:
   ```bash
   claude mcp add --transport http sitewire https://YOUR-SITE/wp-json/sitewire/mcp --header "Authorization: Basic BASE64-VALUE"
   ```

For Codex, put the header in `~/.codex/config.toml` instead of running `codex mcp login`:

```toml
[mcp_servers.sitewire]
url = "https://YOUR-SITE/wp-json/sitewire/mcp/tools"
http_headers = { "Authorization" = "Basic BASE64-VALUE" }
```

Keep this value secret: it works like your password for the API.

## What the assistant can use

On the main address the AI app sees three tools: **discover abilities**, **get ability info** and **execute ability**. On the tools address it sees each ability below as its own tool (without the `sitewire/` part). The abilities (all named `sitewire/...`):

| Group | Abilities | Default |
|---|---|---|
| Site | `get-site-info` | On |
| Posts & pages | `list-posts`, `get-post`, `create-post` (draft by default), `update-post`, `delete-post` (trash; dry run) | On |
| Menus | `list-menus`, `create-menu`, `add-menu-item`, `update-menu-item`, `delete-menu-item`, `delete-menu`, `set-menu-location` | On |
| Media | `create-upload-link` (single-use link, 1–60 minutes) | On |
| SEO (Yoast) | `yoast-get-meta`, `yoast-update-meta` (only when Yoast SEO is active) | On |
| Options | `list-options`, `get-option`, `update-option`, `delete-option` (key settings need `confirm`) | On |
| Files | `list-directory`, `read-file`, `write-file`, `edit-file`, `delete-file` | On |
| Users | `list-users`, `get-user`, `create-user`, `update-user`, `delete-user` | **Off** |
| Run PHP code | `execute-php`, `sandbox-status`, `sandbox-toggle-file` (administrators only) | **Off** |

Turn groups on or off in **Settings → Sitewire → Abilities**. There is also a **read-only** switch that turns off every change.

On the main address, abilities from other plugins also show up if those plugins mark them as public for MCP; they keep their own permission checks and are recorded in the activity log too. The MCP Adapter's own default server (`/wp-json/mcp/mcp-adapter-default-server`) is blocked unless you switch it on.

## Safety

- **Who can connect:** users with `manage_options` (administrators) by default. Change it with the `sitewire_connect_capability` filter. Each ability still checks the user's own capabilities.
- **Files:** `wp-admin/`, `wp-includes/` and every `wp-config.php` are always blocked. `.htaccess`, `.user.ini`, `php.ini` and `web.config` cannot be written. PHP files can only be written inside `wp-content/sitewire-sandbox/`, and only when "Run PHP code" is on. Paths with `..` are refused and symlinks are resolved. `DISALLOW_FILE_MODS` turns off all file writes.
- **Run PHP code:** off by default; it cannot be turned on when `DISALLOW_FILE_MODS` or `SITEWIRE_DISABLE_CODE` is set.
- **Crash recovery:** if a sandbox PHP file causes an error or a fatal error, Sitewire renames it to `.php.disabled` and the site works again on the next request. Emergency switch: add `define( 'SITEWIRE_SAFE_MODE', true );` to `wp-config.php` to load no sandbox files at all.
- **Dry run:** destructive abilities accept `"dry_run": true` and only report what would happen.
- **Rate limits:** client registration, token requests, uploads and MCP calls per user (setting: calls per minute).
- **Activity log:** every call is logged with user, app, ability, result and time. Passwords, tokens and keys are hidden.
- **Connections:** see every connected app and revoke it in one click. Access tokens last 1 hour, refresh tokens 30 days, and refresh tokens rotate on use. Only hashes of tokens are stored.
- **Small database writes:** each write is one small row, and clean-up deletes in small batches. This matters on shared hosting that drops connections on large writes.

## Good to know

- **"Deprecated" notice from the MCP Adapter:** Sitewire ships the MCP Adapter library inside its `vendor/` folder. With `WP_DEBUG` on, the adapter logs a notice that it should be installed as its own plugin. This is only a notice. If you also install the MCP Adapter as a plugin, only one copy is loaded.
- **Subfolder installs** (for example `example.com/blog`) work. Sign-in metadata is then served from a REST address that Sitewire advertises in its `WWW-Authenticate` header.
- **Caches and firewalls** must let the `Authorization` header through and must not cache `/wp-json/sitewire/` or `/.well-known/oauth-*`.
- **ChatGPT connects from OpenAI's servers**, not from your computer. If a security plugin or firewall (for example Wordfence or Cloudflare bot protection) blocks unknown servers, allow requests to `/wp-json/sitewire/` and `/.well-known/oauth-*`. OpenAI publishes its [IP ranges](https://developers.openai.com/api/docs/guides/ip-addresses).
- **After changing ability switches**, refresh the tools in your AI app (in ChatGPT: the plugin's settings page → refresh) so it sees the new list.

## Develop and test

```bash
composer install
composer lint        # PHP syntax check
composer phpcs       # WordPress Coding Standards
bash tests/run-e2e.sh                  # builds a throwaway WordPress (SQLite) and runs OAuth + MCP tests
SITEWIRE_CODE=1 bash tests/run-e2e.sh  # also tests Run PHP code and crash recovery
composer build       # makes build/sitewire-X.Y.Z.zip
```

The end-to-end test needs `php`, `composer`, `python3`, `curl`, `unzip` and `rsync`. It downloads WordPress, WP-CLI and the SQLite Database Integration plugin into `tests/.site/` (ignored by git).

More guides are in [docs/](docs/): [releasing](docs/releasing.md), [MCP Registry](docs/mcp-registry.md), [WordPress.org](docs/wordpress-org.md), [maintaining](docs/maintaining.md).

## GitHub build and WordPress.org build

The ZIP on the [Releases](../../releases) page includes everything above. The WordPress.org build (`sitewire-X.Y.Z-wordpress-org.zip`, also used for the plugin directory) has **content tools only**: Site, Posts & pages, Menus, Media and SEO. It leaves out Options, Files, Users and Run PHP code.

Client metadata documents are off by default in both builds (Settings → Sitewire → Settings). With them off, Sitewire never downloads anything, and ChatGPT registers itself instead.

## Who makes Sitewire

Sitewire is built and maintained by [Smart Leading Solutions LLC](https://smartleading.net/). Need help connecting AI assistants to your WordPress site? Visit [smartleading.net](https://smartleading.net/).

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).

"Model Context Protocol" and "MCP" refer to the open protocol at [modelcontextprotocol.io](https://modelcontextprotocol.io). Claude is a product of Anthropic. Sitewire is an independent project and is not affiliated with Anthropic or the WordPress Foundation.
