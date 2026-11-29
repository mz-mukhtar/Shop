"""Run existing Chromium suites with isolated database, storage and SMTP."""

import argparse
import base64
import json
import hashlib
import os
from pathlib import Path
import shutil
import socket
import struct
import subprocess
import sys
import tempfile
import time
import urllib.request
import zlib


def free_port():
    with socket.socket() as connection:
        connection.bind(("127.0.0.1", 0))
        return connection.getsockname()[1]


def main():
    base = Path(__file__).resolve().parents[1]
    suites = ["inventory", "account", "administration", "catalog", "homepage"]
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--split-document-root", action="store_true", help="Copy public assets to a separate disposable web directory.")
    parser.add_argument("--shelf-label", action="store_true", help="Print and decode the catalog label over disposable loopback HTTPS (openssl, pdftoppm, zbarimg).")
    parser.add_argument("--runtime-root", type=Path, help="Serve an extracted cPanel archive using fixtures from this checkout.")
    parser.add_argument("suites", nargs="*", metavar="SUITE")
    args = parser.parse_args()
    selected = args.suites or suites
    if len(set(selected)) != len(selected) or any(name not in suites for name in selected):
        raise SystemExit("Use unique suite names: " + ", ".join(suites))
    chromium = shutil.which("chromium") or shutil.which("chromium-browser") or shutil.which("google-chrome")
    if not chromium or not shutil.which("node"):
        raise SystemExit("Installed Chromium and Node.js are required; nothing will be installed.")
    application = args.runtime_root.resolve() if args.runtime_root else base
    if args.runtime_root and (
        not (application / "RELEASE.json").is_file()
        or not (application / "vendor/autoload.php").is_file()
        or any(application.glob(".env*"))
    ):
        raise SystemExit("Use a clean, extracted cPanel archive without environment files.")
    if not (application / "public/build/manifest.json").is_file() or (application / "public/hot").exists():
        raise SystemExit("Build assets first; stop the Vite dev server and remove its stale hot marker yourself if needed.")
    # The prefix matches the existing PHP/JS fixture allowlist.
    root = Path(tempfile.mkdtemp(prefix="ethionext-phase3-", dir="/tmp"))
    processes = []
    logs = []

    def protected_files():
        paths = []
        for app_root in {base, application}:
            paths.extend(app_root.joinpath("storage").rglob("*"))
            paths.extend(app_root.joinpath("bootstrap/cache").glob("*"))
            paths.extend([app_root / ".env", app_root / "database/database.sqlite"])
        return {str(path): hashlib.sha256(path.read_bytes()).hexdigest()
                for path in paths if path.is_file() and not path.is_symlink()}

    original_files = protected_files()

    def start(args, filename, cwd=None, env=None):
        handle = open(root / filename, "w")
        logs.append(handle)
        process = subprocess.Popen(args, cwd=cwd, env=env, stdout=handle, stderr=subprocess.STDOUT)
        processes.append(process)
        return process

    try:
        for directory in ["app/private", "app/public", "framework/views", "framework/cache/data", "framework/sessions", "logs", "bootstrap"]:
            (root / "storage" / directory).mkdir(parents=True, exist_ok=True)
        start([sys.executable, str(base / "tests/fixtures/smtp-sink.py"), str(root)], "smtp.log")
        for _ in range(100):
            if (root / "smtp-port").exists():
                break
            time.sleep(0.1)
        else:
            raise RuntimeError("Local SMTP sink did not become ready.")
        http, cdp = free_port(), free_port()
        while http == cdp:
            cdp = free_port()
        env = os.environ | {
            "APP_NAME": "EthioNext Shop", "APP_ENV": "local", "APP_DEBUG": "false",
            "APP_KEY": "base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=",
            "APP_URL": f"http://127.0.0.1:{http}", "DB_CONNECTION": "sqlite",
            "DB_DATABASE": str(root / "browser.sqlite"), "DB_URL": "",
            "CACHE_STORE": "file", "SESSION_DRIVER": "file", "SESSION_DOMAIN": "null",
            "SESSION_SECURE_COOKIE": "false", "QUEUE_CONNECTION": "sync", "LOG_CHANNEL": "null",
            "MAIL_MAILER": "smtp", "MAIL_HOST": "127.0.0.1",
            "MAIL_PORT": (root / "smtp-port").read_text(), "MAIL_URL": "null", "MAIL_REQUIRE_TLS": "false",
            "MAIL_SCHEME": "smtp", "MAIL_USERNAME": "", "MAIL_PASSWORD": "",
            "MAIL_FROM_ADDRESS": "browser@example.test", "MAIL_FROM_NAME": "Browser fixture",
            "LARAVEL_STORAGE_PATH": str(root / "storage"),
            "VIEW_COMPILED_PATH": str(root / "storage/framework/views"),
            "ETHIONEXT_BROWSER_FIXTURE": "1",
            "INERTIA_DEVTOOLS_ENABLED": "false",
        }
        for cache in ["SERVICES", "PACKAGES", "CONFIG", "EVENTS", "ROUTES"]:
            env["APP_" + cache + "_CACHE"] = str(root / "storage/bootstrap" / (cache.lower() + ".php"))
        for fixture in ["catalog-browser.php", "inventory-browser.php"]:
            subprocess.run(["php", str(base / "tests/fixtures" / fixture)], cwd=base, env=env, check=True)

        def chunk(kind, data):
            return struct.pack(">I", len(data)) + kind + data + struct.pack(">I", zlib.crc32(kind + data) & 0xffffffff)

        (root / "test-image.png").write_bytes(
            b"\x89PNG\r\n\x1a\n" + chunk(b"IHDR", struct.pack(">IIBBBBB", 2, 2, 8, 2, 0, 0, 0))
            + chunk(b"IDAT", zlib.compress((b"\0" + b"\x20\x80\x60" * 2) * 2)) + chunk(b"IEND", b"")
        )
        http_env = env.copy()
        if args.runtime_root:
            http_env.update(APP_ENV="preproduction", INERTIA_SSR_ENABLED="false")
            runtime_cache = root / "runtime-bootstrap"
            runtime_cache.mkdir()
            for cache in ["SERVICES", "PACKAGES", "CONFIG", "EVENTS", "ROUTES"]:
                http_env["APP_" + cache + "_CACHE"] = str(runtime_cache / (cache.lower() + ".php"))

        document_root = application / "public"
        if args.split_document_root:
            document_root = root / "web"
            document_root.mkdir()
            shutil.copytree(application / "public/build", document_root / "build")
            for filename in [".htaccess", "favicon.ico", "robots.txt"]:
                shutil.copy2(application / "public" / filename, document_root / filename)
            private_entry = str(application / "public/index.php").replace("\\", "\\\\").replace("'", "\\'")
            (document_root / "index.php").write_text(f"<?php\nrequire '{private_entry}';\n")

        # Laravel reads LARAVEL_STORAGE_PATH from $_ENV/$_SERVER. The HTTP SAPI
        # needs E enabled; getenv alone does not isolate storage_path().
        router = application / "vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php"
        chrome_flags = []
        if args.shelf_label:
            if "catalog" not in selected or not all(shutil.which(tool) for tool in ["openssl", "pdftoppm", "zbarimg"]):
                raise RuntimeError("--shelf-label requires the catalog suite, OpenSSL, Poppler and ZBar.")
            tls = free_port()
            while tls in (http, cdp):
                tls = free_port()
            cert, key = root / "cert.pem", root / "key.pem"
            subprocess.run(["openssl", "req", "-x509", "-newkey", "rsa:2048", "-nodes", "-days", "1", "-subj", "/CN=127.0.0.1",
                            "-addext", "subjectAltName=IP:127.0.0.1", "-keyout", key, "-out", cert], check=True, capture_output=True)
            public_key = subprocess.check_output(["openssl", "pkey", "-in", key, "-pubout", "-outform", "DER"])
            pin = base64.b64encode(hashlib.sha256(public_key).digest()).decode()
            chrome_flags.append(f"--ignore-certificate-errors-spki-list={pin}")
            start(["node", str(base / "tests/fixtures/label-https.mjs"), str(tls), str(http), str(cert), str(key)], "tls.log")
            http_env["APP_URL"] = f"https://127.0.0.1:{tls}"
            # Only the synthetic router accepts the loopback bridge's TLS marker.
            shim = root / "test-router.php"
            shim.write_text("<?php if (isset($_SERVER['HTTP_X_FIXTURE_HTTPS'])) { $_SERVER['HTTPS'] = 'on'; } return require "
                            + json.dumps(str(router)) + ";")
            router = shim
        start(["php", "-d", "variables_order=EGPCS", "-S", f"127.0.0.1:{http}", "-t", str(document_root), str(router)], "server.log", cwd=document_root, env=http_env)
        start([chromium, *chrome_flags, "--headless", "--no-sandbox", "--disable-gpu", "--disable-dev-shm-usage", f"--remote-debugging-port={cdp}", f"--user-data-dir={root}/chromium", "about:blank"], "chromium.log")
        for _ in range(100):
            try:
                with urllib.request.urlopen(f"http://127.0.0.1:{cdp}/json/version", timeout=1):
                    pass
                with urllib.request.urlopen(f"http://127.0.0.1:{http}/up", timeout=1):
                    pass
                break
            except OSError:
                time.sleep(0.1)
        else:
            raise RuntimeError("Isolated browser/server did not become ready.")
        browser_env = os.environ | {
            "CDP_ENDPOINT": f"http://127.0.0.1:{cdp}", "ETHIONEXT_BROWSER_URL": f"http://127.0.0.1:{http}",
            "ETHIONEXT_BROWSER_RUNTIME": str(root), "ETHIONEXT_BROWSER_MAILBOX": str(root / "smtp-messages.json"),
            "ETHIONEXT_BROWSER_INFO": str(root / "browser-info.json"),
            "ETHIONEXT_BROWSER_ARTIFACTS": str(root / "screenshots"), "ETHIONEXT_BROWSER_EXPECT_EMPTY": "0",
        }
        if args.shelf_label:
            browser_env["ETHIONEXT_LABEL_ORIGIN"] = http_env["APP_URL"]
            browser_env["ETHIONEXT_BROWSER_URL"] = http_env["APP_URL"]
            browser_env["NODE_EXTRA_CA_CERTS"] = str(cert)
        for name in selected:
            result = subprocess.run(["node", f"tests/browser/{name}-smoke.mjs"], cwd=base, env=browser_env, capture_output=True, text=True)
            output = result.stdout + result.stderr
            (root / f"{name}-result.txt").write_text(output)
            print(output, end="", flush=True)
            if result.returncode:
                return result.returncode
        return 0
    finally:
        for process in reversed(processes):
            if process.poll() is None:
                process.terminate()
                try:
                    process.wait(timeout=5)
                except subprocess.TimeoutExpired:
                    process.kill()
                    process.wait()
        for handle in logs:
            handle.close()
        print(f"Private disposable browser artifacts (do not commit): {root}")
        if protected_files() != original_files:
            raise RuntimeError("Repository storage/config/database changed during browser tests. Investigate isolation or concurrent local activity; no automatic restore was attempted.")


if __name__ == "__main__":
    raise SystemExit(main())
