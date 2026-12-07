# Releasing a new version

Sitewire uses [semantic versioning](https://semver.org): `MAJOR.MINOR.PATCH`.

- **PATCH** (0.1.0 → 0.1.1): bug fixes only.
- **MINOR** (0.1.0 → 0.2.0): new abilities or settings that don't break anything.
- **MAJOR** (1.x → 2.0.0): changes that can break existing connections or ability names.

While the version starts with `0.`, small breaking changes can go in a MINOR release. Say so in the changelog.

## Steps

1. **Update the version in 4 places** (they must match, or the build stops):
   - `sitewire.php`: the `Version:` line in the header **and** `SITEWIRE_VERSION`.
   - `readme.txt`: `Stable tag:`.
   - `server.json`: `"version"` (and the version inside `packages`, if you add any later).
2. **Write the changes** at the top of `CHANGELOG.md`, and a short line in the `== Changelog ==` part of `readme.txt`.
3. If you tested a newer WordPress, update `Tested up to:` in `readme.txt`.
4. Check locally:
   ```bash
   composer lint && composer phpcs
   bash tests/run-e2e.sh
   composer build        # makes build/sitewire-X.Y.Z.zip
   ```
5. Commit, then tag and push:
   ```bash
   git commit -am "Release 0.2.0"
   git tag v0.2.0
   git push origin main --tags
   ```
6. The **Release** workflow (`.github/workflows/release.yml`) runs on the tag. It checks the code, checks that all 4 versions match the tag, builds the ZIP and creates a GitHub release with the ZIP attached.
7. Optional: publish the new version to the MCP Registry ([mcp-registry.md](mcp-registry.md)) and to WordPress.org ([wordpress-org.md](wordpress-org.md)).

## If something goes wrong

- **"Version mismatch" in the workflow:** fix the version numbers, delete the tag (`git tag -d v0.2.0 && git push origin :refs/tags/v0.2.0`), then tag again.
- **A bad release is already out:** don't change it. Release a new PATCH version with the fix.
