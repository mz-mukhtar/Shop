"""Run the existing guarded suite in an ephemeral MariaDB container."""

import argparse
import os
from pathlib import Path
import secrets
import subprocess
import tempfile
import time


def main():
    parser = argparse.ArgumentParser(description=__doc__, add_help=False)
    parser.add_argument("--mariadb", choices=["10.11.19", "11.4"], default="11.4")
    args, phpunit_args = parser.parse_known_args()
    base = Path(__file__).resolve().parents[1]
    suffix = secrets.token_hex(4)
    name = "ethionext-tests-" + suffix
    runtime = Path(tempfile.mkdtemp(prefix="ethionext-mariadb-", dir="/tmp"))
    password = secrets.token_urlsafe(32)
    database = "ethionext_phase1_test_" + suffix
    settings = runtime / "container.env"
    settings.write_text(
        "MARIADB_RANDOM_ROOT_PASSWORD=1\n"
        f"MARIADB_DATABASE={database}\nMARIADB_USER=ethionext_test\n"
        f"MARIADB_PASSWORD={password}\n"
    )
    settings.chmod(0o600)
    started = False
    try:
        subprocess.run([
            "docker", "run", "-d", "--rm", "--pull=never", "--name", name,
            "--label", "ethionext.disposable=tests", "--tmpfs",
            "/var/lib/mysql:rw,nosuid,size=768m", "--env-file", str(settings),
            "-p", "127.0.0.1::3306", f"mariadb:{args.mariadb}", "--sql-mode=NO_ENGINE_SUBSTITUTION",
        ], check=True, stdout=subprocess.DEVNULL)
        started = True
        port = subprocess.check_output(
            ["docker", "port", name, "3306/tcp"], text=True
        ).strip()
        if not port.startswith("127.0.0.1:"):
            raise RuntimeError("Test database must be loopback-only.")
        for _ in range(45):
            ready = subprocess.run(
                ["docker", "exec", name, "healthcheck.sh", "--connect", "--innodb_initialized"],
                stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
            )
            if ready.returncode == 0:
                break
            time.sleep(1)
        else:
            raise RuntimeError("Disposable MariaDB did not become ready.")
        version = subprocess.check_output(["docker", "exec", "-e", "MYSQL_PWD", name, "mariadb", "-uethionext_test", "-NB",
                                           database, "-e", "SELECT VERSION(), @@SESSION.sql_mode, @@default_storage_engine"],
                                          env=os.environ | {"MYSQL_PWD": password}, text=True).strip()
        print("Server and default session:", version, flush=True)
        env = os.environ | {
            "APP_ENV": "testing", "DB_CONNECTION": "mysql", "DB_URL": "",
            "DB_HOST": "127.0.0.1", "DB_PORT": port.rsplit(":", 1)[1],
            "DB_DATABASE": database, "DB_USERNAME": "ethionext_test",
            "DB_PASSWORD": password, "ETHIONEXT_TEST_MYSQL": "1",
        }
        result = subprocess.run(
            ["php", "vendor/bin/phpunit", *phpunit_args, "--do-not-cache-result"],
            cwd=base, env=env, capture_output=True, text=True,
        )
        output = result.stdout + result.stderr
        (runtime / "phpunit.txt").write_text(output)
        print(output, end="")
        print(f"Test output: {runtime / 'phpunit.txt'}")
        return result.returncode
    finally:
        if started:
            subprocess.run(["docker", "stop", name], check=True, stdout=subprocess.DEVNULL)
        settings.unlink(missing_ok=True)


if __name__ == "__main__":
    raise SystemExit(main())
