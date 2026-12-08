"""End-to-end test for Sitewire: OAuth (DCR + PKCE + consent) then MCP calls.

Usage: python3 -I e2e.py http://localhost:8890 admin PASSWORD
Uses only the Python standard library.
"""
import base64, hashlib, html.parser, http.cookiejar, json, os, re, secrets, sys, urllib.error, urllib.parse, urllib.request

BASE, USER, PASSWORD = sys.argv[1].rstrip("/"), sys.argv[2], sys.argv[3]
MCP = BASE + "/wp-json/sitewire/mcp"
MCP_TOOLS = MCP + "/tools"
CHATGPT_CLIENT = "https://chatgpt.com/oauth/client.json"
CHATGPT_REDIRECT = "https://chatgpt.com/connector_platform_oauth_redirect"
REDIRECT = "http://127.0.0.1:33418/callback"
results = []


def check(name, ok, detail=""):
    results.append((name, ok))
    print(("PASS " if ok else "FAIL ") + name + ("" if ok else "  -> " + str(detail)[:400]))


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k):
        return None


jar = http.cookiejar.CookieJar()
opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar), NoRedirect)


def req(method, url, data=None, headers=None, form=False):
    headers = dict(headers or {})
    body = None
    if data is not None:
        if form:
            body = urllib.parse.urlencode(data).encode()
            headers.setdefault("Content-Type", "application/x-www-form-urlencoded")
        else:
            body = json.dumps(data).encode()
            headers.setdefault("Content-Type", "application/json")
    r = urllib.request.Request(url, data=body, method=method, headers=headers)
    try:
        resp = opener.open(r)
        return resp.status, dict(resp.headers), resp.read().decode("utf-8", "replace")
    except urllib.error.HTTPError as e:
        return e.code, dict(e.headers), e.read().decode("utf-8", "replace")


def hget(headers, name):
    for k, v in headers.items():
        if k.lower() == name.lower():
            return v
    return None


# 1. Unauthenticated MCP request -> 401 with resource_metadata
init = {"jsonrpc": "2.0", "id": 1, "method": "initialize",
        "params": {"protocolVersion": "2025-11-25", "capabilities": {}, "clientInfo": {"name": "e2e", "version": "1"}}}
st, h, body = req("POST", MCP, init)
www = hget(h, "WWW-Authenticate") or ""
m = re.search(r'resource_metadata="([^"]+)"', www)
check("401 + WWW-Authenticate resource_metadata", st == 401 and m, (st, www))
prm_url = m.group(1)

# 2. Discovery
st, h, body = req("GET", prm_url)
prm = json.loads(body)
check("protected resource metadata", st == 200 and prm["resource"] == MCP, body)
issuer = prm["authorization_servers"][0]
st, h, body = req("GET", issuer + "/.well-known/oauth-authorization-server")
asm = json.loads(body)
check("authorization server metadata (S256)", st == 200 and "S256" in asm["code_challenge_methods_supported"] and asm["issuer"] == issuer, body)

# 3. Dynamic client registration
st, h, body = req("POST", asm["registration_endpoint"], {"client_name": "E2E Test Client", "redirect_uris": [REDIRECT],
                                                         "grant_types": ["authorization_code", "refresh_token"],
                                                         "token_endpoint_auth_method": "none"})
reg = json.loads(body)
check("dynamic client registration", st == 201 and reg["client_id"].startswith("sw_"), body)
client_id = reg["client_id"]
st, h, body = req("POST", asm["registration_endpoint"], {"client_name": "bad", "redirect_uris": ["http://evil.example/cb"]})
check("registration refuses plain-http non-loopback redirect", st == 400, body)

# 4. Authorize -> consent redirect
verifier = secrets.token_urlsafe(48)
challenge = base64.urlsafe_b64encode(hashlib.sha256(verifier.encode()).digest()).rstrip(b"=").decode()
state = secrets.token_hex(8)
q = {"response_type": "code", "client_id": client_id, "redirect_uri": REDIRECT, "code_challenge": challenge,
     "code_challenge_method": "S256", "state": state, "scope": "mcp", "resource": MCP}
st, h, body = req("GET", asm["authorization_endpoint"] + "?" + urllib.parse.urlencode(q))
consent_url = hget(h, "Location")
check("authorize redirects to consent screen", st == 302 and consent_url and "admin-post.php" in consent_url, (st, body))

bad = dict(q, code_challenge_method="plain")
st, h, body = req("GET", asm["authorization_endpoint"] + "?" + urllib.parse.urlencode(bad))
bad_loc = hget(h, "Location") or ""
check("authorize rejects non-S256 PKCE (redirects with error + iss)", st == 302 and "error=invalid_request" in bad_loc
      and urllib.parse.parse_qs(urllib.parse.urlparse(bad_loc).query).get("iss") == [issuer], (st, h))

# 5. Not signed in -> login page
st, h, body = req("GET", consent_url)
check("consent asks to log in first", st == 302 and "wp-login.php" in (hget(h, "Location") or ""), (st, hget(h, "Location")))

# 6. Log in
req("GET", BASE + "/wp-login.php")
st, h, body = req("POST", BASE + "/wp-login.php", {"log": USER, "pwd": PASSWORD, "wp-submit": "Log In",
                                                   "redirect_to": consent_url, "testcookie": "1"}, form=True)
check("WordPress login", st == 302, (st, body[:300]))

# 7. Consent page
st, h, body = req("GET", consent_url)
check("consent page shows app name", st == 200 and "E2E Test Client" in body, (st, body[:500]))


class FormParser(html.parser.HTMLParser):
    def __init__(self):
        super().__init__()
        self.fields = {}

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if tag == "input" and a.get("type") == "hidden":
            self.fields[a["name"]] = a.get("value", "")


fp = FormParser()
fp.feed(body)
fields = dict(fp.fields, sitewire_decision="approve")
st, h, body = req("POST", BASE + "/wp-admin/admin-post.php", fields, form=True)
loc = hget(h, "Location") or ""
cb = urllib.parse.parse_qs(urllib.parse.urlparse(loc).query)
check("approve redirects back with code + state + iss", st == 302 and loc.startswith(REDIRECT) and cb.get("state") == [state] and cb.get("iss") == [issuer], (st, loc))
code = cb["code"][0]

# 8. Token exchange
st, h, body = req("POST", asm["token_endpoint"], {"grant_type": "authorization_code", "code": code, "redirect_uri": REDIRECT,
                                                   "client_id": client_id, "code_verifier": "x" * 50}, form=True)
check("token endpoint rejects wrong PKCE verifier", st == 400 and "invalid_grant" in body, body)

# Wrong verifier burned the code; get a fresh one.
st, h, body = req("GET", consent_url)
fp = FormParser(); fp.feed(body)
st, h, body = req("POST", BASE + "/wp-admin/admin-post.php", dict(fp.fields, sitewire_decision="approve"), form=True)
code = urllib.parse.parse_qs(urllib.parse.urlparse(hget(h, "Location")).query)["code"][0]
st, h, body = req("POST", asm["token_endpoint"], {"grant_type": "authorization_code", "code": code, "redirect_uri": REDIRECT,
                                                   "client_id": client_id, "code_verifier": verifier}, form=True)
tok = json.loads(body)
check("token exchange with PKCE", st == 200 and tok["access_token"].startswith("swat_") and tok["token_type"] == "Bearer", body)
st, h, body = req("POST", asm["token_endpoint"], {"grant_type": "authorization_code", "code": code, "redirect_uri": REDIRECT,
                                                   "client_id": client_id, "code_verifier": verifier}, form=True)
check("authorization code is single-use", st == 400, body)

# Drop browser cookies so only the bearer token authenticates from here on.
jar.clear()
AUTH = {"Authorization": "Bearer " + tok["access_token"]}


class Mcp:
    def __init__(self, headers, url=MCP):
        self.url = url
        self.headers = dict(headers, Accept="application/json, text/event-stream")
        self.id = 1
        st, h, body = req("POST", url, init, self.headers)
        self.init_status, self.init_body = st, body
        self.session = hget(h, "Mcp-Session-Id")
        if self.session:
            self.headers["Mcp-Session-Id"] = self.session
            req("POST", url, {"jsonrpc": "2.0", "method": "notifications/initialized"}, self.headers)

    def call(self, method, params=None):
        self.id += 1
        st, h, body = req("POST", self.url, {"jsonrpc": "2.0", "id": self.id, "method": method, "params": params or {}}, self.headers)
        try:
            return st, json.loads(body)
        except ValueError:
            return st, {"raw": body}

    def tool(self, name, args):
        st, r = self.call("tools/call", {"name": name, "arguments": args})
        res = r.get("result", {})
        if res.get("isError"):
            text = " ".join(c.get("text", "") for c in res.get("content", []))
            return True, {"success": False, "error": text}
        data = res.get("structuredContent")
        if data is None:
            try:
                data = json.loads(res["content"][0]["text"])
            except Exception:
                data = r
        return res.get("isError", False), data

    def run(self, ability, params=None):
        return self.tool("mcp-adapter-execute-ability", {"ability_name": ability, "parameters": params or {}})


mcp = Mcp(AUTH)
check("MCP initialize with OAuth token", mcp.init_status == 200 and mcp.session, (mcp.init_status, mcp.init_body[:300]))
st, r = mcp.call("tools/list")
names = [t["name"] for t in r.get("result", {}).get("tools", [])]
check("tools/list has the 3 gateway tools", set(names) >= {"mcp-adapter-discover-abilities", "mcp-adapter-get-ability-info", "mcp-adapter-execute-ability"}, r)

err, data = mcp.tool("mcp-adapter-discover-abilities", {})
abilities = [a["name"] for a in data.get("abilities", [])] if isinstance(data, dict) else []
print("     discovered:", ", ".join(sorted(a for a in abilities if a.startswith("sitewire/"))))
check("discover lists Sitewire abilities", "sitewire/get-site-info" in abilities and "sitewire/create-post" in abilities, data)
if not os.environ.get("SITEWIRE_CODE"):
    check("execute-php hidden while code group is off", "sitewire/execute-php" not in abilities, abilities)

err, data = mcp.tool("mcp-adapter-get-ability-info", {"ability_name": "sitewire/delete-post"})
check("get-ability-info returns schema with dry_run", "dry_run" in json.dumps(data.get("input_schema", {})), data)

err, data = mcp.run("sitewire/get-site-info", {"include_plugins": True})
site = data.get("data", {}) if isinstance(data, dict) else {}
check("execute get-site-info", data.get("success") and site.get("current_user", {}).get("login") == USER, data)

err, data = mcp.run("sitewire/create-post", {"title": "Hello from Sitewire", "content": "<!-- wp:paragraph --><p>Test</p><!-- /wp:paragraph -->", "tags": ["mcp"]})
post_id = data.get("data", {}).get("post", {}).get("id") if data.get("success") else None
check("create-post (draft)", post_id and data["data"]["post"]["status"] == "draft", data)
err, data = mcp.run("sitewire/create-post", {"title": "Bad author", "author": 999999})
check("create-post refuses an author that does not exist", not data.get("success"), data)
err, data = mcp.run("sitewire/update-post", {"id": post_id, "title": "Hello again"})
check("update-post", data.get("success") and data["data"]["post"]["title"] == "Hello again", data)
err, data = mcp.run("sitewire/get-post", {"id": post_id})
check("get-post returns content + tags", data.get("success") and "Test" in data["data"]["content"] and "post_tag" in data["data"]["terms"], data)
err, data = mcp.run("sitewire/delete-post", {"id": post_id, "dry_run": True})
check("delete-post dry_run changes nothing", data.get("success") and data["data"].get("dry_run") is True, data)
err, data = mcp.run("sitewire/get-post", {"id": post_id})
check("post still exists after dry run", data.get("success"), data)
err, data = mcp.run("sitewire/delete-post", {"id": post_id})
check("delete-post moves to trash", data.get("success") and "trash" in data["data"]["message"], data)

err, data = mcp.run("sitewire/list-menus", {})
check("list-menus", data.get("success"), data)
err, data = mcp.run("sitewire/create-menu", {"name": "E2E Menu " + secrets.token_hex(3)})
menu_id = data.get("data", {}).get("menu_id")
err, data = mcp.run("sitewire/add-menu-item", {"menu_id": menu_id, "title": "Home", "url": BASE + "/"})
check("create menu + add item", menu_id and data.get("success"), data)

WPORG = bool(os.environ.get("SITEWIRE_WPORG"))
if WPORG:
    check("WordPress.org build: no options, files or users abilities",
          not any(a.startswith(("sitewire/update-option", "sitewire/read-file", "sitewire/create-user", "sitewire/execute-php")) for a in abilities), abilities)
if "sitewire/update-option" in abilities:
    err, data = mcp.run("sitewire/update-option", {"name": "blogname", "value": "Sitewire Test Renamed"})
    check("update-option (normal option)", data.get("success"), data)
    err, data = mcp.run("sitewire/update-option", {"name": "siteurl", "value": "http://evil.example"})
    check("update-option refuses protected option without confirm", not data.get("success") and "confirm" in data.get("error", ""), data)
    err, data = mcp.run("sitewire/get-option", {"name": "sitewire_settings"})
    check("Sitewire's own settings are locked", not data.get("success"), data)

    err, data = mcp.run("sitewire/update-option", {"name": " siteurl ", "value": "http://evil.example"})
    check("update-option: padded name still needs confirm", not data.get("success") and "confirm" in data.get("error", ""), data)
    err, data = mcp.run("sitewire/update-option", {"name": "SITEURL", "value": "http://evil.example"})
    check("update-option: upper-case name still needs confirm", not data.get("success") and "confirm" in data.get("error", ""), data)
else:
    print("SKIP options checks (not in this build)")

if "sitewire/read-file" in abilities:
    err, data = mcp.run("sitewire/read-file", {"path": "wp-config.php"})
    check("read-file blocks wp-config.php", not data.get("success") and "wp-config" in data.get("error", ""), data)
    err, data = mcp.run("sitewire/read-file", {"path": "wp-includes/version.php"})
    check("read-file blocks wp-includes", not data.get("success"), data)
    err, data = mcp.run("sitewire/read-file", {"path": "wp-content/../wp-config.php"})
    check("read-file blocks .. tricks", not data.get("success"), data)
    err, data = mcp.run("sitewire/write-file", {"path": "wp-content/themes/evil.php", "content": "<?php echo 1;"})
    check("write-file refuses PHP outside sandbox", not data.get("success") and "sandbox" in data.get("error", ""), data)
    err, data = mcp.run("sitewire/write-file", {"path": "wp-content/uploads/sitewire-e2e/note.txt", "content": "hello world"})
    check("write-file text file", data.get("success"), data)
    err, data = mcp.run("sitewire/edit-file", {"path": "wp-content/uploads/sitewire-e2e/note.txt", "old_text": "world", "new_text": "Sitewire"})
    err2, data2 = mcp.run("sitewire/read-file", {"path": "wp-content/uploads/sitewire-e2e/note.txt"})
    check("edit-file + read-file", data.get("success") and data2.get("data", {}).get("content") == "hello Sitewire", (data, data2))
    err, data = mcp.run("sitewire/list-directory", {"path": "wp-content/uploads/sitewire-e2e"})
    check("list-directory", data.get("success") and len(data["data"]["entries"]) == 1, data)
    err, data = mcp.run("sitewire/delete-file", {"path": "wp-content/uploads/sitewire-e2e/note.txt"})
    check("delete-file", data.get("success"), data)
else:
    print("SKIP files checks (not in this build)")

if not os.environ.get("SITEWIRE_CODE"):
    err, data = mcp.run("sitewire/execute-php", {"code": "return 1+1;"})
    check("execute-php refused while switched off", not data.get("success"), data)

err, data = mcp.run("sitewire/create-upload-link", {})
link = data.get("data", {}).get("upload_url")
check("create-upload-link", bool(link), data)
png = base64.b64decode("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==")
boundary = "----sitewire" + secrets.token_hex(6)
mp = (f"--{boundary}\r\nContent-Disposition: form-data; name=\"alt\"\r\n\r\nA dot\r\n"
      f"--{boundary}\r\nContent-Disposition: form-data; name=\"file\"; filename=\"dot.png\"\r\nContent-Type: image/png\r\n\r\n").encode() + png + f"\r\n--{boundary}--\r\n".encode()
up = urllib.request.Request(link, data=mp, method="POST", headers={"Content-Type": "multipart/form-data; boundary=" + boundary})
try:
    r = opener.open(up); st, body = r.status, r.read().decode()
except urllib.error.HTTPError as e:
    st, body = e.code, e.read().decode()
check("upload file through the link", st == 200 and "attachment_id" in body, (st, body))
try:
    r = opener.open(urllib.request.Request(link, data=mp, method="POST", headers={"Content-Type": "multipart/form-data; boundary=" + boundary})); st = r.status
except urllib.error.HTTPError as e:
    st = e.code
check("upload link works only once", st == 403, st)

if os.environ.get("SITEWIRE_CODE"):
    mcp = Mcp(AUTH)
    err, data = mcp.run("sitewire/execute-php", {"code": "echo 'hi '; return get_bloginfo('name');"})
    check("execute-php runs code", data.get("success") and data["data"]["output"] == "hi " and data["data"]["return_value"] == "Sitewire Test Renamed", data)
    err, data = mcp.run("sitewire/execute-php", {"code": "throw new Exception('boom');"})
    check("execute-php reports exceptions", not data.get("success") and "boom" in data.get("error", ""), data)
    err, data = mcp.run("sitewire/write-file", {"path": "wp-content/sitewire-sandbox/broken.php", "content": "<?php\nfunction x( {"})
    check("sandbox write refuses PHP syntax errors", not data.get("success") and "syntax" in data.get("error", ""), data)
    err, data = mcp.run("sitewire/write-file", {"path": "wp-content/sitewire-sandbox/good.php", "content": "<?php\nadd_filter( 'sitewire_e2e', '__return_true' );\n"})
    err2, data2 = mcp.run("sitewire/read-file", {"path": "wp-content/sitewire-sandbox/good.php"})
    check("sandbox write adds ABSPATH guard", data.get("success") and "ABSPATH" in data2.get("data", {}).get("content", ""), (data, data2))
    err, data = mcp.run("sitewire/execute-php", {"code": "return has_filter('sitewire_e2e') ? 'loaded' : 'not loaded';"})
    check("sandbox file loads on next request", data.get("data", {}).get("return_value") == "loaded", data)
    err, data = mcp.run("sitewire/write-file", {"path": "wp-content/sitewire-sandbox/crash.php", "content": "<?php\nsitewire_function_that_does_not_exist();\n"})
    check("write a sandbox file that crashes", data.get("success"), data)
    st, h, body = req("GET", BASE + "/")
    print("     page load with crashing file -> HTTP", st)
    err, data = mcp.run("sitewire/sandbox-status", {})
    files = {f["file"]: f["enabled"] for f in data.get("data", {}).get("files", [])}
    check("crash recovery switched the broken file off", files.get("crash.php.disabled") is False and files.get("good.php") is True, data)
    st, h, body = req("GET", BASE + "/")
    check("site works again after crash recovery", st == 200, st)
    mcp.run("sitewire/delete-file", {"path": "wp-content/sitewire-sandbox/crash.php.disabled"})
    # A real fatal error (cannot be caught): redeclaring a WordPress function.
    err, data = mcp.run("sitewire/write-file", {"path": "wp-content/sitewire-sandbox/fatal.php", "content": "<?php\nfunction wp_die() {}\n"})
    st, h, body = req("GET", BASE + "/")
    print("     page load with fatal file -> HTTP", st)
    st, h, body = req("GET", BASE + "/")
    check("site works again after a real fatal error", st == 200, st)
    err, data = mcp.run("sitewire/sandbox-status", {})
    files = {f["file"]: f["enabled"] for f in data.get("data", {}).get("files", [])}
    check("fatal file was switched off", "fatal.php.disabled" in files, data)
    mcp.run("sitewire/delete-file", {"path": "wp-content/sitewire-sandbox/fatal.php.disabled"})
    mcp.run("sitewire/delete-file", {"path": "wp-content/sitewire-sandbox/good.php"})

# Refresh token rotation
st, h, body = req("POST", asm["token_endpoint"], {"grant_type": "refresh_token", "refresh_token": tok["refresh_token"], "client_id": client_id}, form=True)
tok2 = json.loads(body)
check("refresh token grant", st == 200 and tok2.get("access_token"), body)
st, h, body = req("POST", asm["token_endpoint"], {"grant_type": "refresh_token", "refresh_token": tok["refresh_token"], "client_id": client_id}, form=True)
check("old refresh token cannot be reused", st == 400, body)

# Bad token
st, h, body = req("POST", MCP, init, {"Authorization": "Bearer swat_nope"})
check("invalid token -> 401 invalid_token", st == 401 and 'error="invalid_token"' in (hget(h, "WWW-Authenticate") or ""), (st, h))

# Default adapter server blocked
st, h, body = req("POST", BASE + "/wp-json/mcp/mcp-adapter-default-server", init, AUTH)
check("shared default MCP endpoint is blocked", st in (401, 403), (st, body[:200]))

# Application Password client
app_pw = os.environ.get("SITEWIRE_APP_PASSWORD")
if app_pw:
    basic = base64.b64encode(f"{USER}:{app_pw}".encode()).decode()
    m2 = Mcp({"Authorization": "Basic " + basic})
    err, data = m2.run("sitewire/get-site-info", {"include_plugins": False})
    check("Application Password client can call abilities", m2.session and data.get("success"), data)

# ---------------------------------------------------------------------------
# Second address: every ability as its own tool (for ChatGPT and Codex)
# ---------------------------------------------------------------------------
st, h, body = req("POST", MCP_TOOLS, init)
m = re.search(r'resource_metadata="([^"]+)"', hget(h, "WWW-Authenticate") or "")
check("tools address: 401 + its own resource_metadata", st == 401 and m and m.group(1) != prm_url, (st, h))
st, h, body = req("GET", m.group(1)) if m else (0, {}, "{}")
check("tools address: metadata names the tools address as resource", st == 200 and json.loads(body).get("resource") == MCP_TOOLS, body)


def login():
    req("GET", BASE + "/wp-login.php")
    st, h, body = req("POST", BASE + "/wp-login.php", {"log": USER, "pwd": PASSWORD, "wp-submit": "Log In", "testcookie": "1"}, form=True)
    return st == 302


def oauth_code(client_id, redirect_uri, resource, expect_name=None):
    """Authorize + approve like a browser. Returns (redirect Location, verifier, state, consent body)."""
    ver = secrets.token_urlsafe(48)
    chal = base64.urlsafe_b64encode(hashlib.sha256(ver.encode()).digest()).rstrip(b"=").decode()
    stt = secrets.token_hex(8)
    q = {"response_type": "code", "client_id": client_id, "redirect_uri": redirect_uri, "code_challenge": chal,
         "code_challenge_method": "S256", "state": stt, "scope": "mcp", "resource": resource}
    st, h, body = req("GET", asm["authorization_endpoint"] + "?" + urllib.parse.urlencode(q))
    consent = hget(h, "Location") or ""
    if st != 302 or "admin-post.php" not in consent:
        return "", ver, stt, "authorize: %s %s" % (st, body[:300])
    st, h, page = req("GET", consent)
    f = FormParser(); f.feed(page)
    st, h, body = req("POST", BASE + "/wp-admin/admin-post.php", dict(f.fields, sitewire_decision="approve"), form=True)
    return hget(h, "Location") or "", ver, stt, page


login()

# ChatGPT (default): dynamic client registration with its fixed redirect address.
st, h, body = req("POST", asm["registration_endpoint"], {"client_name": "ChatGPT", "redirect_uris": [CHATGPT_REDIRECT],
                                                         "grant_types": ["authorization_code", "refresh_token"],
                                                         "token_endpoint_auth_method": "none"})
gpt_id = json.loads(body).get("client_id", "") if st == 201 else ""
check("ChatGPT (DCR): registers", bool(gpt_id), (st, body))
loc, ver, stt, page = oauth_code(gpt_id, CHATGPT_REDIRECT, MCP_TOOLS)
cbq = urllib.parse.parse_qs(urllib.parse.urlparse(loc).query)
check("ChatGPT (DCR): approve redirects to chatgpt.com with code + state + iss",
      loc.startswith(CHATGPT_REDIRECT + "?") and cbq.get("state") == [stt] and cbq.get("iss") == [issuer] and cbq.get("code"), loc)
st, h, body = req("POST", asm["token_endpoint"], {"grant_type": "authorization_code", "code": (cbq.get("code") or [""])[0],
                                                   "redirect_uri": CHATGPT_REDIRECT, "client_id": gpt_id,
                                                   "code_verifier": ver, "resource": MCP_TOOLS}, form=True)
check("ChatGPT (DCR): public-client token exchange", st == 200 and "access_token" in body, body)
if st == 200:
    gpt_tok = json.loads(body)["access_token"]
    saved = list(jar)
    jar.clear()
    tm = Mcp({"Authorization": "Bearer " + gpt_tok}, MCP_TOOLS)
    st, r = tm.call("tools/list")
    tools = {t["name"]: t for t in r.get("result", {}).get("tools", [])}
    print("     tools address lists:", ", ".join(sorted(tools)))
    check("tools address: each ability is a tool (short names)", "get-site-info" in tools and "list-posts" in tools and "delete-post" in tools
          and "mcp-adapter-execute-ability" not in tools, list(tools))
    ann = lambda n: tools.get(n, {}).get("annotations", {})
    check("tools address: read tools are marked read-only", ann("list-posts").get("readOnlyHint") is True, ann("list-posts"))
    check("tools address: delete is marked destructive, not read-only",
          ann("delete-post").get("readOnlyHint") is not True and ann("delete-post").get("destructiveHint") is True, ann("delete-post"))
    err, data = tm.tool("get-site-info", {"include_plugins": False})
    check("tools address: call get-site-info directly", not err and data.get("site", {}).get("name"), data)
    err, data = tm.tool("delete-post", {"id": 1, "dry_run": True})
    check("tools address: dry run works directly", not err and data.get("dry_run") is True, data)
    for c in saved:
        jar.set_cookie(c)

# Client ID Metadata Documents: off by default, so nothing is downloaded.
CIMD = bool(os.environ.get("SITEWIRE_CIMD"))
check("CIMD advertised only when switched on", bool(asm.get("client_id_metadata_document_supported")) == CIMD, asm)
if not CIMD:
    v0 = secrets.token_urlsafe(48)
    q = {"response_type": "code", "client_id": CHATGPT_CLIENT, "redirect_uri": CHATGPT_REDIRECT, "state": "x", "code_challenge_method": "S256",
         "code_challenge": base64.urlsafe_b64encode(hashlib.sha256(v0.encode()).digest()).rstrip(b"=").decode()}
    st, h, body = req("GET", asm["authorization_endpoint"] + "?" + urllib.parse.urlencode(q))
    check("CIMD off: an https client_id is refused (no download)", st == 400 and "invalid_client" in body, (st, body[:200]))
elif os.environ.get("SITEWIRE_OFFLINE"):
    print("SKIP ChatGPT CIMD checks (SITEWIRE_OFFLINE is set)")
else:
    loc, ver, stt, page = oauth_code(CHATGPT_CLIENT, CHATGPT_REDIRECT, MCP_TOOLS)
    check("ChatGPT (CIMD): consent page names ChatGPT", "ChatGPT" in page, page[:300])
    cbq = urllib.parse.parse_qs(urllib.parse.urlparse(loc).query)
    check("ChatGPT (CIMD): approve redirects to chatgpt.com with code + state + iss",
          loc.startswith(CHATGPT_REDIRECT + "?") and cbq.get("state") == [stt] and cbq.get("iss") == [issuer] and cbq.get("code"), loc)
    st, h, body = req("POST", asm["token_endpoint"], {"grant_type": "authorization_code", "code": (cbq.get("code") or [""])[0],
                                                       "redirect_uri": CHATGPT_REDIRECT, "client_id": CHATGPT_CLIENT,
                                                       "code_verifier": ver, "resource": MCP_TOOLS}, form=True)
    check("ChatGPT (CIMD): public-client token exchange", st == 200 and "access_token" in body, body)

# Codex: dynamic registration with http://127.0.0.1/callback (no port); login uses a random port.
st, h, body = req("POST", asm["registration_endpoint"], {"client_name": "Codex", "redirect_uris": ["http://127.0.0.1/callback"],
                                                         "grant_types": ["authorization_code", "refresh_token"],
                                                         "token_endpoint_auth_method": "none"})
codex_id = json.loads(body).get("client_id", "") if st == 201 else ""
check("Codex: registers with a port-less loopback callback", bool(codex_id), (st, body))
codex_cb = "http://127.0.0.1:51734/callback"
loc, ver, stt, page = oauth_code(codex_id, codex_cb, MCP)
cbq = urllib.parse.parse_qs(urllib.parse.urlparse(loc).query)
check("Codex: callback on a random port gets code + iss", loc.startswith(codex_cb + "?") and cbq.get("iss") == [issuer] and cbq.get("code"), (loc, page[:200]))
st, h, body = req("POST", asm["token_endpoint"], {"grant_type": "authorization_code", "code": (cbq.get("code") or [""])[0],
                                                   "redirect_uri": codex_cb, "client_id": codex_id, "code_verifier": ver, "resource": MCP}, form=True)
check("Codex: token exchange", st == 200 and "access_token" in body, body)

loc, ver, stt, page = oauth_code(codex_id, "http://127.0.0.1:51734/callback?next=evil", MCP)
check("loopback redirect with a different query is refused", not loc.startswith("http://127.0.0.1"), (loc, page[:200]))
v1 = secrets.token_urlsafe(48)
q = {"response_type": "code", "client_id": codex_id, "redirect_uri": codex_cb, "state": "r", "code_challenge_method": "S256",
     "resource": BASE + "/wp-json/wp/v2",
     "code_challenge": base64.urlsafe_b64encode(hashlib.sha256(v1.encode()).digest()).rstrip(b"=").decode()}
st, h, body = req("GET", asm["authorization_endpoint"] + "?" + urllib.parse.urlencode(q))
loc = hget(h, "Location") or ""
check("resource that is not an MCP address is refused", st == 302 and "error=invalid_target" in loc and "code=" not in loc, (st, loc))
jar.clear()

print()
failed = [n for n, ok in results if not ok]
print(f"{len(results) - len(failed)}/{len(results)} checks passed")
sys.exit(1 if failed else 0)
