=== Sitewire – MCP Server for AI Assistants ===
Contributors: YOUR-WPORG-USERNAME
Tags: mcp, ai, claude, chatgpt, oauth
Requires at least: 6.9
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect Claude, ChatGPT, Codex and other AI assistants to your WordPress site as an MCP server, with OAuth sign-in and an activity log.

== Description ==

Sitewire turns your WordPress site into an MCP (Model Context Protocol) server. AI assistants such as Claude, ChatGPT and Codex can then read and manage your site for you: write drafts, fix menus, update SEO fields, look at files and more.

It is built on the WordPress Abilities API (in core since WordPress 6.9) and the official WordPress MCP Adapter.

Sitewire is made by [Smart Leading](https://smartleading.net/).

**How it connects**

* Main address, for Claude and Claude Code: `https://your-site.com/wp-json/sitewire/mcp`. It shows 3 tools; the AI looks up the abilities it needs.
* Tools address, for ChatGPT and Codex: `https://your-site.com/wp-json/sitewire/mcp/tools`. It shows every ability as its own tool, marked read-only or not, so ChatGPT only asks you to confirm changes.
* Sign in with OAuth 2.1 (PKCE, dynamic client registration and client metadata documents). Add the address in your AI app and approve it on your site. No keys to copy.
* Or use a WordPress Application Password for scripts and other tools.

**What the assistant can do** (each group can be switched on or off)

* Site: a summary of the site, theme, plugins and settings.
* Posts and pages: list, read, create (as drafts by default), update and trash.
* Menus: list, create, add, edit and remove items, set locations.
* Media: create a short-lived, single-use upload link for one file.
* SEO: read and update Yoast SEO title, description, focus keyphrase and more (only when Yoast SEO is active).
* Options: read and update site settings. Important settings need an extra "confirm".
* Files: list, read, write, edit and delete files. wp-admin, wp-includes and wp-config.php are always blocked. PHP files can only be written in a sandbox folder.
* Users (off by default): list, create, update and delete users.
* Run PHP code (off by default, administrators only): run PHP code in the sandbox, with automatic crash recovery.

**Safety first**

* Every action checks the WordPress capabilities of the signed-in user.
* Risky groups are off until you switch them on. A "read-only" switch turns off every change.
* Delete and other destructive actions support a "dry run" that shows what would happen.
* Rate limits on sign-in and on MCP calls.
* An activity log shows who did what, from which app, and when. Secrets are hidden in the log.
* If a sandbox PHP file crashes your site, Sitewire turns that file off and the site comes back on the next page load.
* You can see and revoke every connected app at any time.

== Installation ==

1. Upload the plugin ZIP in Plugins → Add New → Upload Plugin, then activate it.
2. Make sure Settings → Permalinks is not set to "Plain".
3. Go to Settings → Sitewire. The Connect tab shows your MCP address and setup steps.
4. In Claude (claude.ai or Claude Desktop): Settings → Connectors → Add custom connector. Paste the address and click Connect. Log in to WordPress and click Approve.
5. In Claude Code: `claude mcp add --transport http sitewire https://your-site.com/wp-json/sitewire/mcp`, then run `/mcp` and choose Authenticate.
6. In ChatGPT (on the web): open chatgpt.com/plugins, click +, choose "Add custom MCP server", paste the tools address, choose OAuth, then log in to WordPress and click Approve.
7. In Codex: `codex mcp add sitewire --url https://your-site.com/wp-json/sitewire/mcp/tools`, then `codex mcp login sitewire`.

Your site must use HTTPS for Claude and ChatGPT to connect.

== Frequently Asked Questions ==

= Which AI apps work with Sitewire? =

Any MCP client that supports Streamable HTTP. With OAuth: Claude (web, desktop and mobile), Claude Code, ChatGPT, Codex (CLI, app and IDE extension) and other clients that support MCP authorization. With an Application Password: any client that can send an "Authorization" header.

= Which address should I use? =

Both give the same abilities. Use the main address (`/wp-json/sitewire/mcp`) for Claude and Claude Code. Use the tools address (`/wp-json/sitewire/mcp/tools`) for ChatGPT and Codex: every ability is its own tool, so the app knows which tools only read and which make changes.

= Who can connect? =

By default, only users who can "manage_options" (administrators). Developers can change this with the `sitewire_connect_capability` filter. Each action still checks the user's own permissions.

= Is "Run PHP code" safe? =

It is powerful, so it is off by default and only administrators can use it. It cannot be switched on if `DISALLOW_FILE_MODS` or `SITEWIRE_DISABLE_CODE` is set in wp-config.php. Only switch it on if you trust the AI assistant and the people who can connect.

= My site broke after a sandbox file was added. What now? =

Sitewire turns off a sandbox file that causes a fatal error, so the next page load should work. If not, add `define( 'SITEWIRE_SAFE_MODE', true );` to wp-config.php. This stops all sandbox files from loading. Then fix or delete the file in wp-content/sitewire-sandbox/.

= Will this slow down my site? =

No. Sitewire only does work when an MCP request comes in. All its database writes are single small rows, and the daily clean-up deletes in small batches.

= Does it work on multisite? =

It works per site. File and code abilities need a super admin on multisite.

== External services ==

Sitewire does not send data to any outside service by itself.

When an MCP client connects using a "client ID metadata document" (its client ID is an https:// address, for example ChatGPT uses https://chatgpt.com/oauth/client.json), Sitewire downloads that small JSON document from the address the client gave, to read the client's name and allowed redirect addresses. Only the request needed to fetch that document is made; no site data is sent. This happens only during sign-in, and only for clients that use this method.

== Screenshots ==

1. The Connect tab with your MCP address and setup steps.
2. Ability groups with on/off switches.
3. Connected apps, with a Revoke button.
4. The activity log.

== Changelog ==

= 0.2.0 =
* New tools address for ChatGPT and Codex (`/wp-json/sitewire/mcp/tools`): every ability is its own tool, with read-only hints.
* Setup steps for ChatGPT and Codex on the Connect tab.
* Instructions for AI apps sent when they connect.
* Up to 10 connected sessions per user.

= 0.1.0 =
* First release: MCP server over Streamable HTTP, OAuth 2.1 (PKCE, dynamic client registration, client metadata documents), Application Passwords, 9 ability groups, dry runs, rate limits, activity log and crash-safe PHP sandbox.

== Upgrade Notice ==

= 0.2.0 =
Adds a tools address and setup steps for ChatGPT and Codex.

= 0.1.0 =
First release.
