# Listing Sitewire in the MCP Registry

The [MCP Registry](https://registry.modelcontextprotocol.io) is a public list of MCP servers that apps can search. It is still in **preview**, so details may change. Check the [official guide](https://github.com/modelcontextprotocol/registry/tree/main/docs) before publishing.

Sitewire is a "remote" server: each WordPress site has its own address. `server.json` describes it with a URL template, where the user fills in their own domain:

```json
"remotes": [
  {
    "type": "streamable-http",
    "url": "https://{site_domain}/wp-json/sitewire/mcp",
    "variables": { "site_domain": { "description": "...", "isRequired": true } }
  }
]
```

## Before the first publish

1. The GitHub user in `server.json` is `smartseoplugin`. If the repo moves to another user or organization, change it there (and in `sitewire.php` / `composer.json`). The registry name must start with `io.github.<your-user>/` when you sign in with GitHub. (To use your own domain instead, for example `com.example/sitewire`, you prove you own the domain with a DNS or HTTP check. See the official guide.)
2. Make sure the `version` in `server.json` is the same as the plugin version.

## Publish by hand

```bash
brew install mcp-publisher      # or download it from the registry's GitHub releases
mcp-publisher login github      # opens GitHub in the browser
mcp-publisher publish           # reads server.json in this folder
```

Check it worked:

```bash
curl "https://registry.modelcontextprotocol.io/v0/servers?search=sitewire"
```

## Publish from GitHub Actions (optional)

After the release job, add a job with `permissions: id-token: write` that installs `mcp-publisher`, then runs `mcp-publisher login github-oidc` and `mcp-publisher publish`. No secrets are needed for `io.github.*` names.

## Rules to remember

- Each version can be published **once**. You cannot change or re-use a version. Fix mistakes with a new version.
- The registry only stores the description. People still install the plugin from GitHub or WordPress.org.
