=== Sitewire ===
Contributors: smartseoplugin
Tags: mcp, ai, claude, chatgpt, oauth
Requires at least: 6.9
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Let Claude, ChatGPT and Codex write posts, fix menus and update SEO on your WordPress site, through a secure MCP server.

== Description ==

Sitewire turns your WordPress site into an MCP (Model Context Protocol) server. AI assistants such as Claude, ChatGPT and Codex can then read and manage your site for you: write drafts, edit pages, fix menus, add media and update SEO fields.

It is built on the WordPress Abilities API (in core since WordPress 6.9) and the official WordPress MCP Adapter.

Sitewire is made by [Smart Leading Solutions LLC](https://smartleading.net/).

**How it connects**

* Main address, for Claude and Claude Code: `https://your-site.com/wp-json/sitewire/mcp`. It shows 3 tools; the AI looks up the abilities it needs.
* Tools address, for ChatGPT and Codex: `https://your-site.com/wp-json/sitewire/mcp/tools`. It shows every ability as its own tool, marked read-only or not, so ChatGPT only asks you to confirm changes.
* Sign in with OAuth 2.1 (PKCE and dynamic client registration). Add the address in your AI app and approve it on your site. No keys to copy.
* Or use a WordPress Application Password for scripts and other tools.

**What the assistant can do** (each group can be switched on or off)

Sitewire is a content tool. It works with posts, pages, menus, media and SEO fields. It cannot change files, users, plugins, themes or site settings, and it cannot run code.

* Site: a read-only summary of the site (name, addresses, WordPress and PHP versions, theme, plugins and menu locations).
* Posts and pages: list, read, create (as drafts by default), update and trash.
* Menus: list, create, add, edit and remove items, set locations.
* Media: create a short-lived, single-use upload link for one file.
* SEO: read and update Yoast SEO title, description, focus keyphrase and more (only when Yoast SEO is active).

**Safety first**

* Every action checks the WordPress capabilities of the signed-in user.
* A "read-only" switch turns off every change. Publishing needs the user's own publish permission.
* Delete and other destructive actions support a "dry run" that shows what would happen.
* Rate limits on sign-in and on MCP calls.
* An activity log shows who did what, from which app, and when. Secrets are hidden in the log.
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

= Can the AI run code, change files or install plugins? =

No. Sitewire only works with content: posts, pages, menus, media and SEO fields. It cannot run code, change files, manage users, change site settings, or install plugins and themes.

= How do I stop an app from accessing my site? =

Go to Settings → Sitewire → Connections and click Disconnect. Its tokens stop working at once. You can also switch off any ability group, or turn on read-only mode.

= Will this slow down my site? =

No. Sitewire only does work when an MCP request comes in. All its database writes are single small rows, and the daily clean-up deletes in small batches.

= Does it work on multisite? =

Yes, it works per site.

= What does Sitewire store? =

Connected apps, hashed tokens (never the tokens themselves) and an activity log of each AI action: the user, the app, the action, the result, the time and the IP address. It all stays in your own database. Old log entries are deleted automatically (30 days by default).

== External services ==

Sitewire does not send data to any outside service. It has no servers of its own, collects no data and has no tracking.

There is one optional setting, "Client metadata documents", which is off by default. If a site administrator switches it on, then when an AI app identifies itself with a web address (for example ChatGPT uses https://chatgpt.com/oauth/client.json) and a signed-in administrator opens the approval screen, Sitewire downloads that small public JSON file from the app's own address to read the app's name and return address. Only a plain GET request for that file is made; no site data, user data or tokens are sent. The file belongs to the AI app's maker (for example OpenAI for ChatGPT: terms https://openai.com/policies/terms-of-use/ and privacy policy https://openai.com/policies/privacy-policy/; Anthropic for Claude: terms https://www.anthropic.com/legal/consumer-terms and privacy policy https://www.anthropic.com/legal/privacy).

== Screenshots ==

1. The Connect tab with your MCP address and setup steps.
2. Ability groups with on/off switches.
3. Connected apps, with a Revoke button.
4. The activity log.

== Changelog ==

= 0.3.0 =
* Content tools only: posts and pages, menus, media upload links, Yoast SEO fields and a site summary.
* Client metadata documents are now off by default. Sitewire makes no outside requests unless you switch them on.
* Stricter sign-in: the token must be for one of this site's two MCP addresses, and local app return addresses must match exactly (only the port may change).
* Publishing, private and scheduled posts need the user's publish permission; giving a post to another author needs permission to edit others' posts.
* Uploads are turned off in read-only mode.
* Suggested privacy policy text (Settings → Privacy).

= 0.2.1 =
* Credits and links to Smart Leading.
* Ready for the WordPress.org plugin directory.

= 0.2.0 =
* New tools address for ChatGPT and Codex (`/wp-json/sitewire/mcp/tools`): every ability is its own tool, with read-only hints.
* Setup steps for ChatGPT and Codex on the Connect tab.
* Instructions for AI apps sent when they connect.
* Up to 10 connected sessions per user.

= 0.1.0 =
* First release: MCP server over Streamable HTTP, OAuth 2.1 (PKCE, dynamic client registration, client metadata documents), Application Passwords, ability groups, dry runs, rate limits and activity log.

== Upgrade Notice ==

= 0.3.0 =
Security and permission improvements. If an AI app stops working, remove it and connect it again.

= 0.2.1 =
Small update: credits and directory readiness.

= 0.2.0 =
Adds a tools address and setup steps for ChatGPT and Codex.

= 0.1.0 =
First release.
