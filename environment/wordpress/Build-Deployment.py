"""Build a portable site copy from a sanitized export; never read local credentials."""
import argparse
import hashlib
import json
import re
import stat
import zipfile
from functools import lru_cache
from pathlib import Path, PurePosixPath


ROOT = Path(__file__).resolve().parents[2]
SOURCE = ROOT / "source"


def sha256(path):
    with path.open("rb") as stream:
        return hashlib.file_digest(stream, "sha256").hexdigest()


def inside(path, parent):
    resolved = path.resolve(strict=True)
    if not resolved.is_relative_to(parent.resolve(strict=True)):
        raise ValueError("Path escapes the approved directory")
    return resolved


@lru_cache(maxsize=None)
def directory_entries(directory):
    return {entry.name: entry for entry in directory.iterdir()}


def exact_path(relative):
    parts = PurePosixPath(relative).parts
    if not parts or "\\" in relative or relative.startswith("/") or any(p in (".", "..") for p in parts):
        raise ValueError("Non-portable package path")
    current = SOURCE
    for part in parts:
        entry = directory_entries(current).get(part)
        if entry is None:
            raise ValueError("Missing or incorrectly cased site path: " + relative)
        current = entry
        if current.is_symlink() or current.is_junction():
            raise ValueError("Links and junctions require review: " + relative)
    inside(current, SOURCE)
    if not current.is_file():
        raise ValueError("Expected a site file: " + relative)
    return current


def files_under(relative):
    directory = SOURCE / relative
    inside(directory, SOURCE)
    for entry in sorted(directory.rglob("*")):
        if entry.is_symlink() or entry.is_junction():
            raise ValueError("Links and junctions require review")
        if entry.is_file():
            yield entry.relative_to(SOURCE).as_posix()


def file_info(name, size, mode=0o644):
    item = zipfile.ZipInfo(name, (2026, 1, 1, 0, 0, 0))
    item.create_system = 3
    item.external_attr = (stat.S_IFREG | mode) << 16
    item.compress_type = zipfile.ZIP_DEFLATED
    item.file_size = size
    return item


def build(work, output):
    inside(work, ROOT / "temp")
    inside(output.parent, ROOT / "temp")
    if output.exists():
        raise ValueError("Refusing to overwrite a package")
    data = json.loads((work / "data.json").read_text(encoding="utf-8"))
    dependencies = json.loads((ROOT / "environment/dependencies.json").read_text(encoding="utf-8-sig"))
    sql = work / "site.sql"
    if sha256(sql) != data["database_sha256"]:
        raise ValueError("Sanitized SQL checksum mismatch")

    selected = set()
    for entry in SOURCE.iterdir():
        if entry.is_file() and entry.name != "wp-config.php":
            selected.add(entry.name)
    for folder in ("wp-admin", "wp-includes", "wp-content/languages"):
        selected.update(files_under(folder))
    selected.add("wp-content/index.php")
    plugin_folders = set()
    for plugin in data["active_plugins"]:
        if not re.fullmatch(r"[a-z0-9_-]+/[a-zA-Z0-9_.-]+\.php", plugin):
            raise ValueError("Plugin path requires review")
        plugin_folders.add(plugin.split("/")[0])
        exact_path("wp-content/plugins/" + plugin)
    selected.add("wp-content/plugins/index.php")
    for folder in sorted(plugin_folders):
        selected.update(files_under("wp-content/plugins/" + folder))
    for theme in {data["theme"], data["parent_theme"]}:
        if not re.fullmatch(r"[a-z0-9_-]+", theme):
            raise ValueError("Theme path requires review")
        selected.update(files_under("wp-content/themes/" + theme))
    selected.add("wp-content/themes/index.php")
    for relative in data["media_files"]:
        selected.add("wp-content/uploads/" + relative)
    # Public spelling dictionaries and the deny rule are not submission data.
    public_uploads = (
        "wp-content/uploads/aioseo/dictionaries/ru/ru_RU.aff",
        "wp-content/uploads/aioseo/dictionaries/ru/ru_RU.dic",
        "wp-content/uploads/wpcf7_uploads/.htaccess",
    )
    for relative in public_uploads:
        if (SOURCE / relative).exists():
            selected.add(relative)

    hashes = {}
    site_bytes = 0
    folded = set()
    with zipfile.ZipFile(output, "x", compression=zipfile.ZIP_DEFLATED, compresslevel=6, allowZip64=True) as archive:
        for number, relative in enumerate(sorted(selected), 1):
            path = exact_path(relative)
            if path.suffix.lower() in {".exe", ".dll", ".ps1", ".ini", ".env", ".sql", ".log", ".key", ".pem"} or path.name == "wp-config.php":
                raise ValueError("A local configuration or executable was selected: " + relative)
            if relative.casefold() in folded:
                raise ValueError("Case-insensitive duplicate package path")
            folded.add(relative.casefold())
            payload = path.read_bytes()
            hashes[relative] = hashlib.sha256(payload).hexdigest()
            site_bytes += len(payload)
            archive.writestr(file_info("site/" + relative, len(payload)), payload, compresslevel=6)
            if number % 1000 == 0:
                print("Packaged site files:", number, flush=True)
        database_bytes = sql.read_bytes()
        archive.writestr(file_info("database/site.sql", len(database_bytes), 0o600), database_bytes, compresslevel=6)
        manifest = {
            "format_version": 1,
            "site_name": "МойДодыр",
            "target_os": "Ubuntu 24.04 LTS",
            "minimum_php": "8.3",
            "dependencies": {key: dependencies[key]["version"] for key in ("wordpress", "contact_form_7", "aioseo")},
            "configuration": data,
            "site_file_count": len(selected),
            "site_bytes": site_bytes,
            "site_sha256": hashes,
            "database_path": "database/site.sql",
            "deployment_required": [
                "Install compatible Linux web server, PHP extensions and MariaDB; configure website permissions.",
                "Create a new database and restricted database user with a new password; import database/site.sql outside the document root.",
                "Create site/wp-config.php with the new database credentials, table prefix and freshly generated WordPress authentication salts.",
                "Set a new WordPress administrator password using the existing user account; no existing password or hash is included.",
                "Choose the public domain, set HTTPS and replace the recorded local URL using serialization-aware WordPress tooling.",
                "Configure web server permalink rules and deny private uploads; do not expose the SQL dump or package manifest via HTTP.",
                "Review indexing policy and integrations; external service tokens must be configured separately if their features are required.",
                "Test the published pages, administrator access, forms, plugins and responsive layout before submission.",
            ],
            "verified_here": ["sanitized SQL export", "local database restore", "site file hashes and ZIP integrity", "absence of source credentials"],
            "not_verified_here": ["Linux PHP runtime", "public domain and HTTPS", "published website"],
        }
        payload = (json.dumps(manifest, ensure_ascii=False, indent=2) + "\n").encode("utf-8")
        archive.writestr(file_info("package.json", len(payload), 0o600), payload, compresslevel=6)

    directory_entries.cache_clear()
    with zipfile.ZipFile(output) as archive:
        if archive.testzip() is not None:
            raise ValueError("ZIP CRC validation failed")
        if len(archive.namelist()) != len(set(archive.namelist())):
            raise ValueError("Duplicate ZIP entries")
        for relative, expected in hashes.items():
            if hashlib.sha256(archive.read("site/" + relative)).hexdigest() != expected:
                raise ValueError("Archived site file changed: " + relative)
            if sha256(exact_path(relative)) != expected:
                raise ValueError("Original site file changed while packaging: " + relative)
    print(json.dumps({"site_files": len(selected), "media_files": len(data["media_files"]), "site_bytes": site_bytes, "archive_bytes": output.stat().st_size, "source_files_unchanged": True, "zip_integrity": True}, ensure_ascii=False), flush=True)


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("work", type=Path)
    parser.add_argument("output", type=Path)
    arguments = parser.parse_args()
    build(arguments.work, arguments.output)
