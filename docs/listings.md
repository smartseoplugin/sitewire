# Listing Sitewire in MCP directories

Copy-and-paste text and files for MCP directories and marketplaces. Most directories read the GitHub repo (README, the "About" description, topics, and the owner's avatar), so keep those up to date.

## Files

| What | File |
|---|---|
| Logo, 400×400 PNG (most directories ask for this) | `brand/logo-400.png` |
| Logo, 512×512 PNG | `brand/logo-512.png` |
| Logo, SVG | `brand/logo.svg` |
| GitHub avatar (square, no rounded corners), 1024×1024 | `brand/avatar-1024.png` |
| GitHub social preview, 1280×640 | `brand/social-preview-1280x640.png` |
| WordPress.org icon and banners | `.wordpress-org/` |

## Basic details

- **Name:** Sitewire
- **GitHub:** https://github.com/smartseoplugin/sitewire
- **Website:** https://smartleading.net/
- **Author:** Smart Leading Solutions LLC
- **License:** GPL-2.0-or-later (free, open source)
- **Type:** Remote MCP server (Streamable HTTP) that runs inside your own WordPress site. Self-hosted: install the plugin, then connect.
- **Server address:** `https://YOUR-SITE/wp-json/sitewire/mcp` (Claude) or `https://YOUR-SITE/wp-json/sitewire/mcp/tools` (ChatGPT, Codex)
- **Authentication:** OAuth 2.1 (PKCE, dynamic client registration, client ID metadata documents) or WordPress Application Passwords
- **Categories:** CMS / Content management, Website / Developer tools, Marketing / SEO
- **Tags:** wordpress, mcp, mcp-server, cms, seo, yoast, oauth, claude, chatgpt, codex

## Short description (under 100 characters)

> Connect Claude, ChatGPT and Codex to your WordPress site: posts, pages, menus, SEO and files.

## One-paragraph description

> Sitewire is a free WordPress plugin that turns your site into an MCP server. Claude, ChatGPT, Codex and other MCP clients can then read and manage your site: write draft posts, edit pages, fix menus, update Yoast SEO fields, upload media and work with files. Sign-in is OAuth: add your site's address in the AI app, log in to WordPress and click Approve. You choose what the AI may do with on/off switches, a read-only mode and dry runs, and every action is recorded in an activity log. Built on the WordPress Abilities API and the official WordPress MCP Adapter. Made by Smart Leading Solutions LLC (smartleading.net).

## Install steps (for the listing's "How to use" box)

1. Download `sitewire-X.Y.Z.zip` from https://github.com/smartseoplugin/sitewire/releases/latest
2. In WordPress: Plugins → Add New Plugin → Upload Plugin, then activate it.
3. Go to Settings → Sitewire and copy your MCP address.
4. Add it in your AI app (Claude: Settings → Connectors → Add custom connector; ChatGPT: chatgpt.com/plugins → + → Add custom MCP server; Claude Code: `claude mcp add --transport http sitewire URL`; Codex: `codex mcp add sitewire --url URL` then `codex mcp login sitewire`).
5. Log in to WordPress when asked and click Approve.

## Where to submit

| Directory | How |
|---|---|
| MCP Market (mcpmarket.com) | "Submit" on the site, paste the GitHub URL. Uses the repo and the owner's avatar. |
| MCP Marketplace (mcp-marketplace.io) | https://mcp-marketplace.io/submit |
| Official MCP Registry | `mcp-publisher publish` (see [mcp-registry.md](mcp-registry.md)). Other directories copy from it. |
| PulseMCP | https://pulsemcp.com/submit (also reads the official registry) |
| mcp.so | "Submit" on the site, GitHub URL |
| Cline MCP Marketplace | New issue at https://github.com/cline/mcp-marketplace with the repo URL and `brand/logo-400.png` |

## Glama (container build)

Glama starts each server in a Debian container to read its tools. Sitewire runs inside WordPress, so `bin/glama-setup.sh` builds a throwaway WordPress (SQLite) with Sitewire and Yoast SEO, and installs `sitewire-mcp`, which serves every ability as a tool over stdio (`wp mcp-adapter serve --server=sitewire-tools`). On the Glama admin page for the server, under Dockerfile:

- **Build steps:**
  ```json
  ["apt-get update && apt-get install -y --no-install-recommends php-cli php-sqlite3 php-mbstring php-xml php-curl php-zip unzip curl ca-certificates", "bash bin/glama-setup.sh"]
  ```
- **CMD arguments:**
  ```json
  ["/usr/local/bin/sitewire-mcp"]
  ```
- **Environment variables / placeholder parameters:** none (`{}`). No keys or passwords are needed.

Test it on any machine with PHP: `SITEWIRE_WP_DIR=/tmp/wp SITEWIRE_BIN_DIR=/tmp/bin bash bin/glama-setup.sh`, then run `/tmp/bin/sitewire-mcp` and send MCP messages on stdin.
