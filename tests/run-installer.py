"""Browser acceptance of a committed cPanel ZIP on disposable MariaDB and TLS SMTP."""

import argparse
import base64
from datetime import datetime
from contextlib import contextmanager, ExitStack
import hashlib
import json
import os
from pathlib import Path
import secrets
import shutil
import socket
import ssl
import subprocess
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request
import uuid
import zipfile
from zoneinfo import ZoneInfo


BASE = Path(__file__).resolve().parents[1]


def port():
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        return sock.getsockname()[1]


def wait(check, message):
    for _ in range(300):
        try:
            if check():
                return
        except (ConnectionError, urllib.error.URLError, FileNotFoundError):
            pass
        time.sleep(.1)
    raise RuntimeError(message)


@contextmanager
def service(args, **kwargs):
    process = subprocess.Popen(args, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, **kwargs)
    try:
        yield
    finally:
        process.terminate()
        process.wait(timeout=15)


def request(address, data=None, method=None, context=None):
    encoded = json.dumps(data).encode() if data is not None else None
    req = urllib.request.Request(address, method=method, data=encoded, headers={"Content-Type": "application/json"})
    with urllib.request.urlopen(req, timeout=20, context=context) as response:
        return response.read()


class Browser:
    def __init__(self, driver, pin):
        self.driver = driver
        options = {"browserName": "chrome", "goog:chromeOptions": {
            "binary": shutil.which("chromium"),
            "args": ["--headless", "--no-sandbox", "--disable-dev-shm-usage", "--ignore-certificate-errors-spki-list=" + pin]}}
        session = json.loads(request(driver + "/session", {"capabilities": {"alwaysMatch": options}}))["value"]
        self.url = driver + "/session/" + session["sessionId"]

    def command(self, path, data):
        return json.loads(request(self.url + path, data))["value"]

    def run(self, script, *args):
        return self.command("/execute/sync", {"script": script, "args": list(args)})

    def visit(self, url):
        self.command("/url", {"url": url})

    def heading(self, heading):
        wait(lambda: self.run("return document.querySelector('h1')?.innerText") == heading, heading)

    def fill(self, fields):
        self.run("""for(const [name,value] of Object.entries(arguments[0])){
            const el=document.getElementsByName(name)[0];
            const proto=el instanceof HTMLSelectElement?HTMLSelectElement.prototype:HTMLInputElement.prototype;
            Object.getOwnPropertyDescriptor(proto,'value').set.call(el,value);
            el.dispatchEvent(new Event(el instanceof HTMLSelectElement?'change':'input',{bubbles:true}));
        }""", fields)

    def submit(self, selector="main form"):
        self.run("document.querySelector(arguments[0]).requestSubmit()", selector)

    def screenshot(self, path):
        path.write_bytes(base64.b64decode(json.loads(request(self.url + "/screenshot"))["value"]))


@contextmanager
def database(root, password, series):
    name = "shop-installer-" + secrets.token_hex(4)
    file = root / "database.env"
    control_password = secrets.token_hex(32)
    file.write_text("MARIADB_ROOT_PASSWORD=" + control_password + "\nMARIADB_DATABASE=shop_fresh\n")
    subprocess.run(["docker", "run", "--rm", "--pull=never", "-d", "--name", name, "--tmpfs", "/var/lib/mysql:rw,nosuid,size=768m",
                    "--env-file", str(file), "-p", "127.0.0.1::3306", f"mariadb:{series}", "--sql-mode=NO_ENGINE_SUBSTITUTION", "--character-set-server=utf8mb3", "--collation-server=utf8mb3_general_ci"], check=True, stdout=subprocess.DEVNULL)
    try:
        wait(lambda: subprocess.run(["docker", "exec", name, "healthcheck.sh", "--connect", "--innodb_initialized"],
                                    stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL).returncode == 0, "MariaDB startup")
        def query(sql, user="root"):
            return subprocess.check_output(["docker", "exec", "-i", "-e", "MYSQL_PWD", name, "mariadb", "--default-character-set=utf8mb4", "-u" + user, "-NB"],
                                           input=sql, text=True, env=os.environ | {"MYSQL_PWD": control_password if user == "root" else password}).strip()
        literal = password.replace("\\", "\\\\").replace("'", "''")
        query("CREATE USER 'shop_operator'@'%' IDENTIFIED BY '" + literal + "';")
        rights = "SELECT,INSERT,UPDATE,DELETE,CREATE,ALTER,INDEX,EVENT,EXECUTE"
        query(f"GRANT {rights} ON `shop\\_fresh`.* TO 'shop_operator'@'%';")
        query("CREATE DATABASE shop_existing; GRANT ALL ON shop_existing.* TO 'shop_operator'@'%'; CREATE TABLE shop_existing.keep_me(id INT);")
        query("CREATE DATABASE shop_cli CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT " + rights + " ON shop_cli.* TO 'shop_operator'@'%';"
              "CREATE DATABASE shop_restricted; GRANT SELECT ON shop_restricted.* TO 'shop_operator'@'%';")
        profile = query("USE shop_fresh; SELECT VERSION(), @@session.sql_mode, @@character_set_database, @@default_storage_engine;", "shop_operator")
        assert query("SELECT COUNT(*) FROM information_schema.USER_PRIVILEGES WHERE PRIVILEGE_TYPE <> 'USAGE'", "shop_operator") == "0"
        print("Fresh server profile (ordinary user, zero global privileges):", profile, flush=True)
        assert profile.split("\t")[1:] == ["NO_ENGINE_SUBSTITUTION", "utf8mb3", "InnoDB"]
        yield subprocess.check_output(["docker", "port", name, "3306/tcp"], text=True).strip().split(":")[-1], query
    finally:
        subprocess.run(["docker", "stop", "-t", "3", name], stdout=subprocess.DEVNULL, check=True)


def verify_account_messages(browser, origin, admin, mailbox):
    def visible(name):
        wait(lambda: browser.run("return !!document.getElementsByName(arguments[0])[0]", name), name)

    def received(recipient, key):
        wait(lambda: any(m["to"] == recipient and key in m for m in mailbox()), "Received " + key)
        mail = next(m for m in reversed(mailbox()) if m["to"] == recipient and key in m)
        assert mail["plain"] and mail["html"] and mail["unicode"]
        return mail[key]

    owner = "invited-owner@example.test"
    browser.run("document.querySelector('main a[href$=create]').click()")
    visible("address")
    browser.fill({"name": "የቡና ገበያ", "address": "Bole, Addis Ababa"})
    browser.submit()
    visible("owner_email")
    browser.fill({"owner_name": "Synthetic Owner", "owner_email": owner})
    browser.submit()
    visible("plan_id")
    options = browser.run("return Array.from(document.querySelector('[name=plan_id]').options).filter(o=>o.value).map(o=>o.value)")
    assert len(options) == 3
    browser.fill({"plan_id": options[-1]})
    browser.submit()
    visible("current_password")
    browser.fill({"current_password": admin["password"]})
    browser.submit()
    invitation = received(owner, "resetUrl")
    wait(lambda: browser.run(r"return /^\/platform\/shops\/\d+$/.test(location.pathname)"), "New shop detail")
    detail = browser.run("return location.pathname")
    assert invitation.startswith(origin + "/invitation#")
    request(browser.url + "/cookie", method="DELETE")
    browser.visit(invitation)
    visible("password_confirmation")
    wait(lambda: browser.run("return !location.hash && document.querySelector('[name=email]').value===arguments[0]", owner), "Invitation loaded")
    new_password = "Synthetic-Owner!" + secrets.token_hex(10) + "1"
    browser.fill({"password": new_password, "password_confirmation": new_password})
    browser.submit()
    wait(lambda: browser.run("return location.pathname==='/login'"), "Invitation accepted")
    browser.fill({"email": owner, "password": new_password})
    browser.submit()
    visible("code")
    browser.submit()
    browser.fill({"code": received(owner, "code")})
    browser.submit("main form:nth-of-type(2)")
    wait(lambda: browser.run("return location.pathname==='/account'"), "Pending owner account")
    request(browser.url + "/cookie", method="DELETE")
    browser.visit(origin + "/forgot-password")
    visible("email")
    browser.fill({"email": admin["email"]})
    browser.submit()
    recovery = received(admin["email"], "resetUrl")
    assert recovery.startswith(origin + "/reset-password#")
    browser.visit(recovery)
    visible("password_confirmation")
    wait(lambda: browser.run("return !location.hash && !!document.querySelector('[name=email]').value"), "Recovery loaded")
    replacement = "Recovered-One!" + secrets.token_hex(10) + "1"
    browser.fill({"password": replacement, "password_confirmation": replacement})
    browser.submit()
    wait(lambda: browser.run("return location.pathname==='/login'"), "Password changed")
    browser.fill({"email": admin["email"], "password": replacement})
    browser.submit()
    wait(lambda: browser.run("return location.pathname==='/platform'"), "Recovered admin signed in")
    return detail, replacement, owner, new_password


def verify_shop_day(browser, origin, account, query):
    detail, admin_password, owner, owner_password = account

    def api(path, data=None):
        result = browser.run("""const [path, data]=arguments;
            const token=document.cookie.split('; ').find(c=>c.startsWith('XSRF-TOKEN=')).split('=').slice(1).join('=');
            const headers={Accept:'application/json','Content-Type':'application/json','X-XSRF-TOKEN':decodeURIComponent(token)};
            return fetch(path,{method:data===null?'GET':'POST',headers,body:data===null?null:JSON.stringify(data)})
                .then(async r=>({status:r.status, payload:(r.ok && r.headers.get('content-type')?.includes('application/json'))
                    ?await r.json():null, path:new URL(r.url).pathname}));""", path, data)
        assert result["status"] == 200, (path, result["status"])
        return result["payload"] if result["payload"] is not None else result["path"]

    def operation(path, data):
        return api("/shop/" + path, data | {"operation_key": str(uuid.uuid4())})

    api(detail + "/status", {"status": "active", "current_password": admin_password})
    request(browser.url + "/cookie", method="DELETE")
    browser.visit(origin + "/login")
    wait(lambda: browser.run("return !!document.querySelector('[name=password]')"), "Owner sign in")
    browser.fill({"email": owner, "password": owner_password})
    browser.submit()
    wait(lambda: browser.run("return location.pathname==='/shop'"), "Active owner workspace")
    name = "የቡና ፍሬ 🌱"
    api("/shop/products", {"sku": "QA-COFFEE", "name": name, "selling_price": "100.00", "unit": "pcs"})
    api("/shop/suppliers", {"name": "የቡና ማህበር"})
    item = api("/shop/receipts/lookup/products?q=QA-COFFEE")["items"][0]
    assert item["name"] == name
    supplier = api("/shop/receipts/lookup/suppliers")["items"][0]
    for quantity, cost in [("2", "40"), ("3", "50")]:
        receipt = operation("receipts", {"supplier_id": supplier["id"], "received_date": datetime.now(ZoneInfo("Africa/Addis_Ababa")).date().isoformat(),
                            "transport_total": "0", "labor_total": "0", "lines": [{"product_id": item["id"],
                            "unit": "pcs", "quantity": quantity, "unit_purchase_cost": cost, "stock_status": "saleable"}]})
        assert receipt.startswith("/shop/receipts/") and receipt.rsplit("/", 1)[1].isdigit()
        api(receipt + "/post", {"confirmed": True, "lock_version": 1, "operation_key": str(uuid.uuid4())})
    till = operation("sales/drawer/till.create", {"name": "Front counter"})["id"]
    drawer = operation("sales/drawer/cash.open", {"till": till, "amount": "100"})["id"]
    cart = {"session": drawer, "lines": [{"product_id": item["id"], "unit": "pcs", "quantity": "3"}]}
    quote = api("/shop/sales/quote", cart)
    assert quote["total"] == "300.00"
    sale = operation("sales/checkout", cart | {"tender": "350", "token": quote["token"]})["id"]
    line = int(query("SELECT id FROM shop_fresh.sale_lines WHERE sale_id=" + str(int(sale))))
    assert query("SELECT total_cogs_minor FROM shop_fresh.sales") == "13000"
    operation("settings/returns", {"mode": "one", "staff": []})
    refund = operation("returns/request/" + str(sale), {"items": [{"line": line, "quantity": "1", "disposition": "resellable"}],
                       "reason": "Customer return", "evidence": "Inspected", "session": drawer})["id"]
    operation("returns/approve/" + str(refund), {"version": 1})
    operation("returns/post/" + str(refund), {"version": 1})
    assert query("SELECT refund_minor,reversed_cogs_minor FROM shop_fresh.customer_returns").split() == ["10000", "5000"]
    operation("sales/drawer/cash.close", {"session": drawer, "amount": "300"})
    browser.visit(origin + "/shop/reports")
    totals = browser.run("""return JSON.parse(document.querySelector('script[data-page]').textContent).props.totals""")
    assert [totals[k] for k in ("net_sales", "net_cogs", "gross_profit", "variance")] == [20000, 8000, 12000, 0]
    print("PASS installed web shop day: two FIFO lots, 300 ETB sale, 100 refund, net sales 200, net COGS 80, gross profit 120, drawer variance 0; four-byte Unicode round trip", flush=True)


def verify_sessions(app, root, env):
    subprocess.run(["php", str(BASE / "tests/fixtures/mariadb-session.php")], cwd=app, env=env, check=True)
    for runtime in ("web", "cli"):
        samples = json.loads((root / (runtime + "-session.json")).read_text())
        assert samples["connected"]["id"] != samples["reconnected"]["id"]
        if runtime == "cli":
            assert samples["installer1"]["id"] != samples["installer2"]["id"] and "migration" in samples
        for label, sample in samples.items():
            expected_database = "shop_fresh" if runtime == "web" or label.startswith("installer") else "shop_cli"
            assert sample["db"] == expected_database
            assert sample["server_mode"] == "NO_ENGINE_SUBSTITUTION" and sample["charset"] == "utf8mb4"
            assert {"STRICT_TRANS_TABLES", "NO_ENGINE_SUBSTITUTION", "ONLY_FULL_GROUP_BY"} <= set(sample["mode"].split(","))
            print(f"PASS {runtime}/{label} {sample['charset']} {sample['mode']}", flush=True)


def scenario(archive, layout, evidence, series):
    with tempfile.TemporaryDirectory(prefix="ethionext-phase3-", dir="/tmp") as temp, ExitStack() as stack:
        root = Path(temp)
        app = root / "ethionext-shop"
        with zipfile.ZipFile(archive) as bundle:
            bundle.extractall(root)
        secret = secrets.token_urlsafe(40)
        secret_file = app / "storage/app/setup-secret"
        secret_file.write_text(secret)
        secret_file.chmod(0o600)
        password = secrets.token_hex(12) + """ ' "$ punctuation"""
        (root / "smtp-password").write_text(password)
        dbport, query = stack.enter_context(database(root, password, series))
        key, cert = root / "key.pem", root / "cert.pem"
        subprocess.run(["openssl", "req", "-x509", "-newkey", "rsa:2048", "-nodes", "-days", "1", "-subj", "/CN=127.0.0.1",
                        "-addext", "subjectAltName=IP:127.0.0.1", "-keyout", str(key), "-out", str(cert)], check=True, capture_output=True)
        public_key = subprocess.check_output(["openssl", "pkey", "-in", str(key), "-pubout", "-outform", "DER"])
        pin = base64.b64encode(hashlib.sha256(public_key).digest()).decode()
        stack.enter_context(service(["python3", str(BASE / "tests/fixtures/smtp-sink.py"), str(root), "--tls"]))
        wait(lambda: (root / "smtp-port").is_file(), "SMTP sink startup")
        web = app / "public"
        if layout == "split":
            web = root / "public_html"
            shutil.copytree(app / "public", web)
            (web / "index.php").write_text("<?php require " + repr(str(app / "public/index.php")) + ";")
        router = root / "router.php"
        router.write_text("""<?php
if (isset($_SERVER['HTTP_X_FIXTURE_HTTPS'])) { $_SERVER['HTTPS']='on'; }
if (!is_file(__DIR__.'/deny')) { $_SERVER['REMOTE_USER']='controlled-fixture'; }
if (is_file(__DIR__.'/bad-root')) { $_SERVER['DOCUMENT_ROOT']=__DIR__; }
if ($_SERVER['REQUEST_URI']==='/platform' && is_file(__DIR__.'/ethionext-shop/.env')) {
    register_shutdown_function(static function () { require """ + repr(str(BASE / "tests/fixtures/mariadb-session.php")) + """; });
}
return require """ + repr(str(app / "vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php")) + ";")
        plain, secure, chrome = port(), port(), port()
        origin = "https://127.0.0.1:" + str(secure)
        env = {k: v for k, v in os.environ.items() if not k.startswith(("APP_", "DB_", "MAIL_", "LARAVEL_"))}
        stack.enter_context(service(["php", "-d", "variables_order=EGPCS", "-d", "openssl.cafile=" + str(cert),
                                     "-S", f"127.0.0.1:{plain}", "-t", str(web), str(router)], cwd=web, env=env))
        stack.enter_context(service(["node", str(BASE / "tests/fixtures/label-https.mjs"), str(secure), str(plain), str(cert), str(key)]))
        tls = ssl.create_default_context(cafile=cert)
        wait(lambda: request(origin, context=tls), "HTTPS setup startup")
        def status(url, expected, method="GET"):
            try:
                request(url, method=method, context=tls)
            except urllib.error.HTTPError as exc:
                assert exc.code == expected, (expected, exc.code)
                return
            raise AssertionError("Expected HTTP " + str(expected))
        status(f"http://127.0.0.1:{plain}/setup", 403)
        (root / "deny").touch()
        status(origin + "/setup", 403)
        (root / "deny").unlink()
        (root / "bad-root").touch()
        status(origin + "/setup", 503)
        (root / "bad-root").unlink()
        status(origin + "/setup", 422, "POST")
        stack.enter_context(service(["chromedriver", f"--port={chrome}"]))
        driver = f"http://127.0.0.1:{chrome}"
        wait(lambda: request(driver + "/status"), "ChromeDriver startup")
        browser = Browser(driver, pin)
        stack.callback(lambda: request(browser.url, method="DELETE"))
        browser.command("/goog/cdp/execute", {"cmd": "Emulation.setDeviceMetricsOverride", "params": {
            "width": 360, "height": 800, "deviceScaleFactor": 1, "mobile": False}})
        def shot(name):
            if evidence and layout == "preferred":
                browser.screenshot(evidence / (name + ".png"))
        browser.visit(origin)
        browser.heading("Welcome to shop setup")
        shot("01-requirements")
        browser.fill({"secret": "wrong"}); browser.submit()
        wait(lambda: browser.run("return !!document.querySelector('[role=alert]')"), "Wrong secret denial")
        browser.fill({"secret": secret}); browser.submit()
        browser.heading("Connect your database")
        shot("02-database")
        db = {"db_host": "127.0.0.1", "db_port": dbport, "database": "shop_existing", "db_user": "shop_operator", "db_password": "invalid"}
        browser.fill(db); browser.submit()
        wait(lambda: browser.run("return document.body.innerText.includes('Connection failed')"), "Bad DB credentials")
        db["db_password"] = password
        browser.fill(db); browser.submit()
        wait(lambda: browser.run("return document.body.innerText.includes('already contains')"), "Nonempty database denial")
        assert "ALTER DATABASE" not in browser.run("return document.body.innerText")
        assert query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='shop_existing'") == "1"
        db["database"] = "shop_restricted"
        browser.fill(db); browser.submit()
        wait(lambda: browser.run("return document.body.innerText.includes('Missing database privileges')"), "Restricted user guidance")
        db["database"] = "shop_fresh"
        browser.fill(db); browser.submit()
        wait(lambda: browser.run("return document.body.innerText.includes('verified empty database uses utf8mb3')"), "Empty schema charset guidance")
        correction = "ALTER DATABASE `shop_fresh` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
        assert correction in browser.run("return document.body.innerText")
        assert query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='shop_fresh'") == "0"
        query(correction, "shop_operator")

        browser.fill(db); browser.submit()
        browser.heading("Configure site and mail")
        shot("03-mail")
        settings = {"site_name": """ሸገር "Coffee" & Tea""", "site_url": origin, "smtp_host": "127.0.0.1",
                    "smtp_port": (root / "smtp-port").read_text(), "smtp_user": "operator", "smtp_password": "wrong",
                    "sender": "shop@example.test", "recipient": "recipient@example.test"}
        browser.fill(settings); browser.submit()
        wait(lambda: browser.run("return document.body.innerText.includes('SMTP did not accept')"), "Bad SMTP credentials")
        settings["smtp_password"] = password
        browser.fill(settings); browser.submit()
        browser.heading("Confirm inbox delivery")
        mailbox = lambda: json.loads((root / "smtp-messages.json").read_text())
        assert len(mailbox()) == 1 and mailbox()[0]["to"] == settings["recipient"]
        shot("04-received")
        browser.run("document.querySelector('[name=received]').click()"); browser.submit()
        browser.heading("Create the site administrator")
        shot("05-administrator")
        admin = {"email": "first@example.test", "name": "Synthetic Operator", "password": "Synthetic-" + secrets.token_hex(10) + "1!"}
        browser.fill(admin | {"password_confirmation": admin["password"]}); browser.submit()
        browser.heading("Review and install")
        shot("06-confirmation")
        journal = app / "storage/app/setup-progress.json"
        initial = json.loads(journal.read_text())
        assert admin["password"] not in journal.read_text()
        if layout in ("split", "interrupted"):
            # Stop after a known committed migration before continuing in a new browser session.
            fields = browser.run("return Object.fromEntries(new FormData(document.querySelector('form')))")
            cookies = json.loads(request(browser.url + "/cookie"))["value"]
            headers = {"Cookie": "; ".join(c["name"] + "=" + c["value"] for c in cookies)}
            first = urllib.request.Request(origin + "/setup", data=urllib.parse.urlencode(fields).encode(), headers=headers)
            with urllib.request.urlopen(first, context=tls, timeout=20) as response:
                assert response.status == 200
            assert json.loads(journal.read_text())["step"] == "migrating"
            assert query("SELECT COUNT(*) FROM shop_fresh.migrations") == "1"
        if layout == "interrupted":
            query("CREATE TABLE shop_fresh.cache (sentinel INT);")
            browser.visit(origin + "/setup")
            wait(lambda: browser.run("return !!document.querySelector('[role=alert]')"), "Migration collision")
            browser.visit(origin + "/setup")
            wait(lambda: browser.run("return document.body.innerText.includes('without a completion record')"), "Uncertain DDL state")
            assert json.loads(journal.read_text())["key"] == initial["key"]
            assert query("SHOW COLUMNS FROM shop_fresh.cache LIKE 'sentinel';") and not (app / ".env").exists()
            print("PASS interrupted MariaDB migration preserved evidence and key; retry stopped safely", flush=True)
            return
        if layout == "split":
            request(browser.url + "/cookie", method="DELETE")
            browser.visit(origin + "/setup")
            browser.heading("Welcome to shop setup")
            browser.fill({"secret": secret})
        browser.submit()
        browser.heading("Your shop is ready")
        if layout == "split":
            print("PASS resumed after a committed migration using a new operator session", flush=True)
        shot("07-complete")
        config = json.loads((app / ".shop-settings.json").read_text())
        assert config["database.connections.mysql.password"] == password == config["mail.mailers.smtp"]["password"]
        assert config["app.name"] == settings["site_name"] and initial["key"] in (app / ".env").read_text()
        assert not journal.exists() and not secret_file.exists()
        assert all((f.stat().st_mode & 0o077) == 0 for f in (app / ".env", app / ".shop-settings.json"))
        assert query("SELECT COUNT(*) FROM shop_fresh.users WHERE is_platform_admin=1") == "1"
        assert query("SELECT COUNT(*) FROM shop_fresh.subscription_plans") == "3"
        original = (app / ".env").read_bytes()
        status(origin + "/setup", 404)
        status(origin + "/setup", 404, "POST")
        browser.run("document.querySelector('a[href*=login]').click()")
        wait(lambda: browser.run("return !!document.querySelector('[name=password]')"), "Login form")
        browser.fill({k: admin[k] for k in ("email", "password")}); browser.submit()
        wait(lambda: browser.run("return !!document.querySelector('[name=code]')"), "Verification notice")
        if layout == "preferred":
            (root / "smtp-password").write_text("rotated synthetic password")
            browser.submit()
            wait(lambda: browser.run("return document.body.innerText.includes('could not send')"), "Actionable SMTP failure")
            assert query("SELECT COUNT(*) FROM shop_fresh.otp_codes WHERE delivery_status='failed'") == "1"
            (root / "smtp-password").write_text(password)
            # Exercise the real resend interval after SMTP is repaired.
            time.sleep(61)
            browser.visit(origin + "/account/verify-email")
            wait(lambda: browser.run("return !!document.querySelector('[name=code]')"), "Verification retry form")
        browser.submit()
        wait(lambda: any(m.get("code") for m in mailbox()), "Received verification email")
        message = next(m for m in mailbox() if "code" in m)
        assert message["html"] and message["plain"] and message["unicode"] and settings["site_name"] in message["subject"]
        browser.fill({"code": message["code"]}); browser.submit("main form:nth-of-type(2)")
        wait(lambda: browser.run("return location.pathname==='/platform'"), "Verified platform landing")
        assert query("SELECT COUNT(*) FROM shop_fresh.users WHERE email_verified_at IS NOT NULL") == "1"
        assert (app / ".env").read_bytes() == original
        for path in (app / "storage/logs").glob("*.log"):
            log = path.read_text()
            assert all(private not in log for private in (password, secret, initial["key"], message["code"], admin["password"]))
        # Re-extraction may bring a new front controller. Even a fresh gate secret cannot reopen a live install.
        secret_file.write_text(secrets.token_urlsafe(40))
        secret_file.chmod(0o600)
        status(origin + "/setup", 404, "POST")
        assert query("SELECT COUNT(*) FROM shop_fresh.users") == "1"
        if layout == "preferred":
            account = verify_account_messages(browser, origin, admin, mailbox)
            verify_shop_day(browser, origin, account, query)
            verify_sessions(app, root, env)
            if evidence:
                for name in ("verification", "invitation", "recovery"):
                    html = root / ("redacted-" + name + ".html")
                    assert "#token=" not in html.read_text()
                    browser.visit(html.as_uri())
                    browser.screenshot(evidence / ("email-" + name + ".png"))
            print("PASS received owner invitation, owner verification and administrator recovery over authenticated TLS SMTP; new password reached platform overview", flush=True)
        print("PASS", layout, "ZIP installation, requirements/gate, negative DB/SMTP checks, inbox, three plans, sole admin, key retention, closure and OTP login", flush=True)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("archive", type=Path)
    parser.add_argument("--mariadb", choices=["10.11.19", "11.4"], default="11.4")
    parser.add_argument("--layout", action="append", choices=["preferred", "split", "interrupted"])
    parser.add_argument("--evidence", type=Path)
    args = parser.parse_args()
    os.umask(0o077)
    if args.evidence:
        args.evidence.mkdir(exist_ok=True, parents=True)
    for layout in args.layout or ["preferred", "split", "interrupted"]:
        scenario(args.archive, layout, args.evidence, args.mariadb)
