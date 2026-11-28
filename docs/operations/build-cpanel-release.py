"""Build a cPanel archive from a committed source snapshot and both lockfiles."""

import argparse
import gzip
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import tarfile
import tempfile


REPOSITORY = Path(__file__).resolve().parents[2]
RUNTIME_PATHS = (
    "app",
    "artisan",
    "bootstrap/app.php",
    "bootstrap/providers.php",
    "bootstrap/cache/.gitignore",
    "composer.json",
    "composer.lock",
    "config",
    "database/migrations",
    "database/seeders/DatabaseSeeder.php",
    "database/seeders/SubscriptionPlanSeeder.php",
    "public/.htaccess",
    "public/favicon.ico",
    "public/index.php",
    "public/robots.txt",
    "resources/views",
    "routes",
)


def git_output(*arguments):
    return subprocess.check_output(["git", *arguments], cwd=REPOSITORY, text=True).strip()


def copy_path(source, release, relative):
    origin = source / relative
    target = release / relative
    target.parent.mkdir(parents=True, exist_ok=True)
    if origin.is_dir():
        shutil.copytree(origin, target, symlinks=True)
    else:
        shutil.copy2(origin, target, follow_symlinks=False)


def verify_release(release):
    for path in release.rglob("*"):
        relative = path.relative_to(release)
        if path.is_symlink() or any(part in {".git", ".github", "node_modules"} for part in relative.parts):
            raise RuntimeError(f"Unexpected release entry: {relative}")
        if path.name.startswith((".env", "storage.sqlite")) or path.name in {"auth.json", "hot", "DemoShopSeeder.php"}:
            raise RuntimeError(f"Local or development artifact in release: {relative}")
        if path.suffix.lower() in {".log", ".sqlite", ".sqlite3", ".db", ".sql", ".zip", ".tgz"}:
            raise RuntimeError(f"Log, data file or archive in release: {relative}")
        if relative.parts[0] != "vendor" and path.suffix.lower() in {".key", ".pem", ".p12", ".pfx"}:
            raise RuntimeError(f"Unexpected key or certificate file in release: {relative}")
        if path.is_file() and relative.parts[0] == "storage" and path.name != ".gitignore":
            raise RuntimeError(f"Nonempty runtime storage in release: {relative}")
        if path.is_file() and relative.parts[:2] == ("bootstrap", "cache") and path.name != ".gitignore":
            raise RuntimeError(f"Generated application cache in release: {relative}")

    lock = json.loads((release / "composer.lock").read_text())
    installed = json.loads((release / "vendor/composer/installed.json").read_text())
    locked_packages = {package["name"]: package["version"] for package in lock["packages"]}
    installed_packages = {package["name"]: package["version"] for package in installed["packages"]}
    if installed_packages != locked_packages:
        raise RuntimeError("Installed vendor tree does not match the production lockfile packages.")

    build = release / "public/build"
    manifest = json.loads((build / "manifest.json").read_text())
    for entry in ("resources/css/app.css", "resources/js/app.jsx"):
        if entry not in manifest:
            raise RuntimeError(f"Missing Vite entry: {entry}")
    for entry in manifest.values():
        for name in [entry["file"], *entry.get("css", []), *entry.get("assets", [])]:
            asset = build / name
            if not asset.is_file() or not asset.resolve().is_relative_to(build.resolve()):
                raise RuntimeError(f"Missing or invalid generated asset: {name}")


def write_archive(release, archive, source_timestamp):
    def normalize(entry):
        entry.uid = entry.gid = 0
        entry.uname = entry.gname = ""
        entry.mtime = source_timestamp
        return entry

    with archive.open("wb") as stream:
        with gzip.GzipFile(fileobj=stream, filename="", mode="wb", mtime=0) as compressed:
            with tarfile.open(fileobj=compressed, mode="w", format=tarfile.PAX_FORMAT) as bundle:
                bundle.add(release, arcname="ethionext-shop", filter=normalize)


def build(source_commit, output_dir, php, composer):
    revision = git_output("rev-parse", "--verify", "--end-of-options", f"{source_commit}^{{commit}}")
    timestamp = int(git_output("show", "-s", "--format=%ct", revision))
    archive = output_dir / f"ethionext-shop-{revision[:12]}-cpanel.tar.gz"
    checksum = archive.with_suffix(archive.suffix + ".sha256")
    output_dir.mkdir(parents=True, exist_ok=True)
    if archive.exists() or checksum.exists():
        raise RuntimeError("The release output already exists. Choose an empty output directory.")

    with tempfile.TemporaryDirectory(prefix="ethionext-cpanel-build-") as directory:
        temporary = Path(directory)
        source, release = temporary / "source", temporary / "release"
        source.mkdir()
        revision_archive = temporary / "source.tar"
        subprocess.run(["git", "archive", "--format=tar", "-o", str(revision_archive), revision], cwd=REPOSITORY, check=True)
        with tarfile.open(revision_archive) as tree:
            tree.extractall(source, filter="data")
        for relative in RUNTIME_PATHS:
            copy_path(source, release, relative)
        for placeholder in (source / "storage").rglob(".gitignore"):
            copy_path(source, release, placeholder.relative_to(source))

        env = {key: value for key, value in os.environ.items() if not key.startswith(
            ("APP_", "DB_", "VITE_", "MAIL_", "AWS_", "COMPOSER_", "NPM_CONFIG_", "npm_config_")
        )}
        env.update(
            APP_ENV="production",
            APP_DEBUG="false",
            COMPOSER_HOME=str(temporary / "composer"),
            NPM_CONFIG_USERCONFIG=os.devnull,
            NPM_CONFIG_CACHE=str(temporary / "npm"),
        )
        php_version = subprocess.check_output(
            [php, "-r", 'if (PHP_INT_SIZE !== 8 || !extension_loaded("pdo_mysql")) exit(1); echo PHP_VERSION;'],
            cwd=release, env=env, text=True,
        )
        subprocess.run([php, composer, "validate", "--strict", "--no-check-publish"], cwd=release, env=env, check=True)
        subprocess.run(
            [php, composer, "install", "--no-dev", "--prefer-dist", "--optimize-autoloader", "--no-interaction", "--no-progress"],
            cwd=release, env=env, check=True,
        )
        subprocess.run([php, composer, "check-platform-reqs", "--no-dev"], cwd=release, env=env, check=True)
        for generated in (release / "bootstrap/cache").glob("*.php"):
            generated.unlink()

        (source / "vendor").symlink_to(release / "vendor", target_is_directory=True)
        subprocess.run(["npm", "ci"], cwd=source, env=env, check=True)
        subprocess.run(["npm", "run", "build"], cwd=source, env=env, check=True)
        copy_path(source, release, "public/build")
        node_version = subprocess.check_output(["node", "--version"], cwd=source, env=env, text=True).strip()
        (release / "RELEASE.json").write_text(json.dumps({
            "source_commit": revision,
            "php_build_version": php_version,
            "node_build_version": node_version,
        }, indent=2) + "\n")
        verify_release(release)

        with tempfile.TemporaryDirectory(prefix=".cpanel-publish-", dir=output_dir) as publishing:
            staged_archive, staged_checksum = Path(publishing) / archive.name, Path(publishing) / checksum.name
            write_archive(release, staged_archive, timestamp)
            with staged_archive.open("rb") as stream:
                digest = hashlib.file_digest(stream, "sha256").hexdigest()
            staged_checksum.write_text(f"{digest}  {archive.name}\n")
            os.link(staged_archive, archive)
            try:
                os.link(staged_checksum, checksum)
            except OSError:
                archive.unlink()
                raise

    print(f"Source commit: {revision}")
    print(f"Release archive: {archive}")
    print(f"SHA-256: {digest}")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--commit", required=True, help="Git revision to package. Only committed files are read.")
    parser.add_argument("--output", required=True, type=Path)
    parser.add_argument("--php", default=shutil.which("php"))
    parser.add_argument("--composer", default=shutil.which("composer"), help="Path to a Composer PHAR or PHP entry point.")
    arguments = parser.parse_args()
    if not arguments.php or not arguments.composer:
        parser.error("PHP and a Composer PHP entry point are required.")
    build(arguments.commit, arguments.output.resolve(), arguments.php, arguments.composer)
