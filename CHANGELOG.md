# Changelog

All notable changes to Sitewire are listed here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [0.2.1] - 2026-12-07

### Added
- WordPress.org build: `bash bin/build-zip.sh --wporg` makes `sitewire-X.Y.Z-wordpress-org.zip` without the PHP sandbox and "Run PHP code". In that build PHP files can never be written. The GitHub build is unchanged.
- Credits and links to Smart Leading (plugin author, readme, settings page).

### Changed
- `readme.txt` describes the WordPress.org build.

## [0.2.0] - 2026-12-06

### Added
- Second MCP address for ChatGPT and Codex: `/wp-json/sitewire/mcp/tools`. It shows every Sitewire ability as its own tool (for example `list-posts`, `update-post`) with read-only and destructive hints, so ChatGPT only asks for confirmation before tools that change something. The main address `/wp-json/sitewire/mcp` still shows the 3 gateway tools.
- Connect tab: step-by-step setup for ChatGPT and Codex (CLI, app and IDE extension), including a Codex `config.toml` example for Application Passwords.
- Server instructions sent to AI apps when they connect (how to use the tools, dry runs, drafts).
- Tests for a ChatGPT-style sign-in (Client ID Metadata Document from chatgpt.com, stable redirect URI, public-client token exchange) and a Codex-style sign-in (`http://127.0.0.1/callback` registered without a port, random port at login).

### Changed
- Up to 10 MCP sessions per user (was 5), so Claude, ChatGPT and Codex can be connected at the same time.

## 0.1.0 - 2026-12-06 (not published)

### Added
- MCP server at `/wp-json/sitewire/mcp` (Streamable HTTP), built on the WordPress Abilities API and the official MCP Adapter 0.7.2, with the `discover-abilities`, `get-ability-info` and `execute-ability` tools.
- OAuth 2.1 sign-in: PKCE (S256), dynamic client registration, Client ID Metadata Documents, refresh-token rotation, token revocation and a consent screen. Application Passwords also work.
- Abilities: site information; posts and pages; menus; options (with protected options and hidden secrets); users; files (wp-admin, wp-includes and wp-config.php blocked); run PHP code (administrators only, off by default); Yoast SEO fields; temporary upload links.
- Crash-safe sandbox for PHP files: a file that crashes the site is switched off automatically. `SITEWIRE_SAFE_MODE` emergency switch.
- Dry-run option on every destructive ability.
- Settings screen: ability group switches, read-only mode, rate limit, connected apps with Disconnect, and an activity log of every ability call.

[Unreleased]: https://github.com/smartseoplugin/sitewire/compare/v0.2.1...HEAD
[0.2.1]: https://github.com/smartseoplugin/sitewire/releases/tag/v0.2.1
[0.2.0]: https://github.com/smartseoplugin/sitewire/releases/tag/v0.2.0
