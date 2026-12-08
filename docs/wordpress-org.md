# Submitting to WordPress.org

Listing on WordPress.org lets people install Sitewire from **Plugins → Add New** and get automatic updates.

## Before you submit

1. The WordPress.org account is `smartseoplugin` (it is in `Contributors:` in `readme.txt`).
2. Check the plugin slug is free: `https://wordpress.org/plugins/sitewire/` should show "not found". If it is taken, choose another name and change the slug, text domain and folder name everywhere.
3. Build the WordPress.org ZIP: `bash bin/build-zip.sh --wporg`. It leaves out the PHP sandbox and "Run PHP code" (`includes/class-sandbox.php` and `includes/abilities/class-code-abilities.php`); the plugin notices they are missing and turns that feature off. Always submit this ZIP, never the GitHub one. Install it on a clean site with `WP_DEBUG` on and check for errors and notices.
4. Run the [Plugin Check](https://wordpress.org/plugins/plugin-check/) plugin on that site and fix what it reports.
5. Check `readme.txt` with the [readme validator](https://wordpress.org/plugins/developers/readme-validator/).

## Submit

Upload `build/sitewire-X.Y.Z.zip` at <https://wordpress.org/plugins/developers/add/>. A volunteer reviews it by hand; this can take a few weeks. Answer their emails from the plugins team address and fix what they ask.

## Things reviewers may ask about

- **"Run PHP code" and file editing.** Reviewers are careful with plugins that run code or change files. Be ready to explain: it is off by default, administrators only, blocked by `DISALLOW_FILE_MODS`, uses no `eval`, keeps PHP files in a protected sandbox folder, and logs every call. They may still ask you to remove it from the WordPress.org version. If so, a simple option is to remove `includes/abilities/class-code-abilities.php` and the `code` group from the WordPress.org build and keep the full version on GitHub.
- **Bundled libraries in `vendor/`.** The MCP Adapter and its dependencies are GPL-compatible and included on purpose. List them in the readme if asked. Make sure the ZIP contains no dev tools (the build uses `composer install --no-dev`).
- **Outside requests.** The "External services" part of `readme.txt` explains the only one (fetching a client's metadata document during sign-in).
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
