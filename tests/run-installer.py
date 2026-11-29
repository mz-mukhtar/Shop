"""Browser acceptance of a committed cPanel ZIP on disposable MariaDB and TLS SMTP."""

import argparse
import base64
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
import zipfile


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
def database(root, password):
    name = "shop-installer-" + secrets.token_hex(4)
    file = root / "database.env"
    file.write_text("MARIADB_ROOT_PASSWORD=" + password + "\nMARIADB_DATABASE=shop_fresh\nMARIADB_USER=shop_operator\nMARIADB_PASSWORD=" + password + "\n")
    subprocess.run(["docker", "run", "--rm", "--pull=never", "-d", "--name", name, "--tmpfs", "/var/lib/mysql:rw,nosuid,size=768m",
                    "--env-file", str(file), "-p", "127.0.0.1::3306", "mariadb:11.4"], check=True, stdout=subprocess.DEVNULL)
    try:
        wait(lambda: subprocess.run(["docker", "exec", name, "healthcheck.sh", "--connect", "--innodb_initialized"],
                                    stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL).returncode == 0, "MariaDB startup")
        def query(sql):
            return subprocess.check_output(["docker", "exec", "-i", "-e", "MYSQL_PWD", name, "mariadb", "-uroot", "-NB"],
                                           input=sql, text=True, env=os.environ | {"MYSQL_PWD": password}).strip()
        query("CREATE DATABASE shop_existing; GRANT ALL ON shop_existing.* TO 'shop_operator'@'%'; CREATE TABLE shop_existing.keep_me(id INT);")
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
    browser.fill({"plan_id": options[0]})
    browser.submit()
    visible("current_password")
    browser.fill({"current_password": admin["password"]})
    browser.submit()
    invitation = received(owner, "resetUrl")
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


def scenario(archive, layout, evidence):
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
        dbport, query = stack.enter_context(database(root, password))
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
        db["database"] = "shop_fresh"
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
        if layout == "interrupted":
            # Reserve a table from the second migration to exercise MariaDB's real DDL failure.
            fields = browser.run("return Object.fromEntries(new FormData(document.querySelector('form')))")
            cookies = json.loads(request(browser.url + "/cookie"))["value"]
            headers = {"Cookie": "; ".join(c["name"] + "=" + c["value"] for c in cookies)}
            first = urllib.request.Request(origin + "/setup", data=urllib.parse.urlencode(fields).encode(), headers=headers)
            with urllib.request.urlopen(first, context=tls, timeout=20) as response:
                assert response.status == 200
            assert json.loads(journal.read_text())["step"] == "migrating"
            assert query("SELECT COUNT(*) FROM shop_fresh.migrations") == "1"
            query("CREATE TABLE shop_fresh.cache (sentinel INT);")
            browser.visit(origin + "/setup")
            wait(lambda: browser.run("return !!document.querySelector('[role=alert]')"), "Migration collision")
            browser.visit(origin + "/setup")
            wait(lambda: browser.run("return document.body.innerText.includes('without a completion record')"), "Uncertain DDL state")
            assert json.loads(journal.read_text())["key"] == initial["key"]
            assert query("SHOW COLUMNS FROM shop_fresh.cache LIKE 'sentinel';") and not (app / ".env").exists()
            print("PASS interrupted MariaDB migration preserved evidence and key; retry stopped safely", flush=True)
            return
        browser.submit()
        browser.heading("Your shop is ready")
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
            verify_account_messages(browser, origin, admin, mailbox)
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
    parser.add_argument("--layout", action="append", choices=["preferred", "split", "interrupted"])
    parser.add_argument("--evidence", type=Path)
    args = parser.parse_args()
    os.umask(0o077)
    if args.evidence:
        args.evidence.mkdir(exist_ok=True, parents=True)
    for layout in args.layout or ["preferred", "split", "interrupted"]:
        scenario(args.archive, layout, args.evidence)
