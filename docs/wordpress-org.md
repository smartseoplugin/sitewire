# Submitting to WordPress.org

Listing on WordPress.org lets people install Sitewire from **Plugins → Add New** and get automatic updates.

## Before you submit

1. The WordPress.org account is `smartseoplugin` (it is in `Contributors:` in `readme.txt`).
2. Check the plugin slug is free: `https://wordpress.org/plugins/sitewire/` should show "not found". If it is taken, choose another name and change the slug, text domain and folder name everywhere.
3. Build the WordPress.org ZIP: `bash bin/build-zip.sh --wporg`. It is content tools only: it leaves out the PHP sandbox, `class-path-guard.php`, and the Run PHP code, Files, Users and Options ability classes. The plugin notices they are missing and hides those groups. Test it with `SITEWIRE_WPORG=1 bash tests/run-e2e.sh`. Always submit this ZIP, never the GitHub one. Install it on a clean site with `WP_DEBUG` on and check for errors and notices.
4. Run the [Plugin Check](https://wordpress.org/plugins/plugin-check/) plugin on that site and fix what it reports.
5. Check `readme.txt` with the [readme validator](https://wordpress.org/plugins/developers/readme-validator/).

## Submit

Upload `build/sitewire-X.Y.Z.zip` at <https://wordpress.org/plugins/developers/add/>. A volunteer reviews it by hand; this can take a few weeks. Answer their emails from the plugins team address and fix what they ask.

## Things reviewers may ask about

- **Remote administration.** The first review (December 2026) said that letting an AI app change files, users and site settings counts as remote administration, which needs an independent security audit. So since 0.3.0 the WordPress.org build has content tools only. Do not add file, user, option, plugin or code abilities to the WordPress.org build without talking to the review team first. The full version stays on GitHub.
- **Bundled libraries in `vendor/`.** The MCP Adapter and its dependencies are GPL-compatible and included on purpose. List them in the readme if asked. Make sure the ZIP contains no dev tools (the build uses `composer install --no-dev`).
- **Outside requests.** The "External services" part of `readme.txt` explains the only one: fetching a client's metadata document during sign-in, which only happens when the "Client metadata documents" setting is on (off by default).
- **Trademarks.** Don't use "WordPress" or "Claude" at the start of the plugin name.

## After approval: publishing with SVN

WordPress.org uses SVN, not Git:

```bash
svn checkout https://plugins.svn.wordpress.org/sitewire sitewire-svn
cd sitewire-svn
# Put the contents of the built ZIP (not the folder itself) into trunk/
rm -rf trunk/* && unzip -q ../build/sitewire-0.2.1-wordpress-org.zip -d /tmp/sw && cp -R /tmp/sw/sitewire/. trunk/
svn add --force trunk
svn cp trunk tags/0.2.1
svn commit -m "Release 0.2.1" --username smartseoplugin
```

Banners, icons and screenshots go in the top-level `assets/` folder of SVN, not in `trunk/`. They are ready in this repo's `.wordpress-org/` folder (`icon.svg`, `icon-128x128.png`, `icon-256x256.png`, `banner-772x250.png`, `banner-1544x500.png`); copy them with `cp .wordpress-org/* ../sitewire-svn/assets/` and `svn add` them. The source SVGs for every logo are in `brand/`.

For each new version: update `trunk/`, copy it to `tags/X.Y.Z`, and make sure `Stable tag:` in `trunk/readme.txt` matches.
