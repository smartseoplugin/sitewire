# Changelog

All notable changes to Sitewire are listed here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [0.3.0] - 2026-12-08

Changes after the WordPress.org plugin review.

### Changed
- WordPress.org build is content tools only: it also leaves out the Files, Users and Options ability groups (and `class-path-guard.php`). Groups whose code is not in the build are hidden everywhere. The GitHub build still has every group.
- Client ID Metadata Documents are off by default (new setting "Client metadata documents"). When on, a document is only downloaded on the consent screen, for a signed-in user who may connect apps; the public authorize address and the token endpoint never make outgoing requests. `client_id_metadata_document_supported` is only advertised when on. ChatGPT uses dynamic client registration otherwise.
- Resource indicators must be exactly one of the two MCP addresses, and bearer tokens are only accepted when their resource is one of them.
- Loopback redirect URIs must match scheme, host, path and query; only the port may differ.
- Consent screen parameters are sanitized.
- Rate-limit transients use the `sitewire_rl_` prefix.

### Security
- `create-post` / `update-post`: `publish`, `private` and `future` need the post type's publish capability; setting another author needs `edit_others_posts`.
- `create-user`: a role other than the site's default role needs `promote_users`.
- Media upload links refuse uploads while read-only mode is on.
- Options: names are trimmed and compared without case before the protected and locked checks.

### Added
- Suggested privacy policy text about the activity log.
- Tests: ChatGPT sign-in with dynamic registration, CIMD only with `SITEWIRE_CIMD=1`, a `SITEWIRE_WPORG=1` mode for the content-only build, refused resource and loopback-query mismatches, padded option names.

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

[Unreleased]: https://github.com/smartseoplugin/sitewire/compare/v0.3.0...HEAD
[0.3.0]: https://github.com/smartseoplugin/sitewire/releases/tag/v0.3.0
[0.2.1]: https://github.com/smartseoplugin/sitewire/releases/tag/v0.2.1
[0.2.0]: https://github.com/smartseoplugin/sitewire/releases/tag/v0.2.0
