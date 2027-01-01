#!/usr/bin/env python3
"""Build one deployment package from committed sources, never from a running site."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import shlex
import subprocess
import tarfile
import tempfile
import time
import zipfile

ROOT = Path(__file__).resolve().parent.parent
PACKAGE = "MiaoCCBlog-dist.zip"
SOURCES = (
    ".editorconfig", ".gitignore", "LICENSE", "README.md", "INSTALL.md", "THIRD_PARTY_NOTICES.md",
    "app", "bin", "database", "deploy", "docs", "public/index.php", "resources", "templates", "tests",
    "composer.json", "composer.lock", "package.json", "package-lock.json", "tsconfig.json", "vite.config.js",
)
PRIVATE = re.compile(
    r"(^|/)(?:\.git|storage|node_modules|\.well-known)(?:/|$)|(^|/)(?:\.env(?:\..*)?|auth\.json|\.user\.ini)$"
    r"|\.(?:pem|p12|key|credentials|mmdb(?:\.gz)?|sqlitedb|sqlite[0-9-]*\w*|bak|log|map)$", re.I
)


def git(*args):
    return subprocess.check_output(["git", *args], cwd=ROOT).decode().strip()


def safe(name):
    parts = name.split("/")
    if (not name or "\\" in name or ":" in name or any(s in {"", ".", ".."} for s in parts)
            or any(ord(c) < 32 for c in name) or PRIVATE.search(name)):
        raise ValueError(f"不允许打包此路径 {name!r}")


def extract(sha, work):
    # Do not inherit any untracked media, previous bundles, symlinks, or local configuration.
    archive = work.parent / "source.tar"
    subprocess.run(["git", "archive", "--format=tar", "-o", str(archive), sha, "--", *SOURCES],
                   cwd=ROOT, check=True)
    files = {}
    with tarfile.open(archive) as source:
        for item in source:
            if item.isdir():
                continue
            safe(item.name)
            if not item.isfile() or item.name in files:
                raise ValueError(f"源码包含链接或重复路径 {item.name}")
            path = work / item.name
            path.parent.mkdir(parents=True, exist_ok=True)
            content = source.extractfile(item).read()
            files[item.name] = content
            path.write_bytes(content)
    return files


def build(work):
    composer = shlex.split(os.environ.get("COMPOSER_BINARY", "composer"))
    env = os.environ.copy()
    for key in ("MIAO_STORAGE", "MIAO_GEMINI_SOCKET", "COMPOSER", "COMPOSER_VENDOR_DIR", "COMPOSER_BIN_DIR"):
        env.pop(key, None)
    env["COMPOSER_ROOT_VERSION"] = "dev-main"
    for command in (
        [*composer, "validate", "--strict", "--no-plugins"],
        [*composer, "install", "--no-interaction", "--no-dev", "--no-plugins", "--no-scripts",
         "--no-progress", "--prefer-dist", "--optimize-autoloader"],
        [*composer, "check-platform-reqs", "--no-dev", "--no-plugins"],
        ["npm", "ci", "--ignore-scripts", "--include=dev", "--no-audit", "--no-fund"],
        ["npm", "run", "build"],
    ):
        subprocess.run(command, cwd=work, env=env, check=True)


def assemble(files, work, sha, stamp):
    for name, data in files.items():
        if (work / name).is_symlink() or (work / name).read_bytes() != data:
            raise ValueError(f"构建期间源文件发生变化 {name}")
    for folder in ["vendor", "public/build"]:
        for path in [work / folder, *(work / folder).rglob("*")]:
            name = path.relative_to(work).as_posix()
            safe(name)
            if path.is_symlink() or (not path.is_file() and not path.is_dir()):
                raise ValueError(f"构建产物必须是普通文件或目录 {name}")
            if path.is_file():
                files[name] = path.read_bytes()
    for name in ("vendor/autoload.php", "public/build/icons.svg", "public/build/.vite/manifest.json",
                 "public/build/.vite/notices.txt", "LICENSE", "THIRD_PARTY_NOTICES.md", "INSTALL.md"):
        if not files.get(name):
            raise ValueError(f"缺少部署文件 {name}")
    for name, data in files.items():
        if str(work).encode() in data or re.search(
            rb"-----BEGIN [A-Z ]*PRIVATE KEY-----|AIza[\w-]{35}|gh[pousr]_[a-zA-Z0-9]{35,}|/studio-[a-f0-9]{32}", data
        ):
            raise ValueError(f"文件可能包含本机路径或私有内容 {name}")
    version = "v" + time.strftime("%Y%m%d", stamp) + "-" + sha[:8]
    manifest = {
        "format": 1, "version": version, "commit": sha, "committed_at": time.strftime("%Y-%m-%dT%H:%M:%SZ", stamp),
        "files": {name: hashlib.sha256(data).hexdigest() for name, data in sorted(files.items())},
    }
    files["RELEASE.json"] = (json.dumps(manifest, ensure_ascii=False, indent=2) + "\n").encode()
    return version


def write_archive(files, sha, stamp, target):
    with zipfile.ZipFile(target, "w") as archive:
        for name, data in sorted(files.items()):
            item = zipfile.ZipInfo(f"MiaoCCBlog-{sha[:8]}/{name}", date_time=stamp[:6])
            item.create_system = 3
            item.external_attr = (0o100755 if name in ("bin/blog", "bin/package.py") else 0o100644) << 16
            archive.writestr(item, data, compress_type=zipfile.ZIP_DEFLATED, compresslevel=9)
    with zipfile.ZipFile(target) as check:
        if check.testzip() is not None:
            raise ValueError("ZIP 校验失败")
    digest = hashlib.sha256(target.read_bytes()).hexdigest()
    target.with_suffix(".zip.sha256").write_text(f"{digest}  {target.name}\n", encoding="ascii")
    return digest


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--output", type=Path, default=ROOT / "dist")
    args = parser.parse_args()
    output = args.output.resolve()
    if output == ROOT or ROOT / "public" in (output, *output.parents):
        parser.error("请将输出目录设在 public 之外的独立目录。")
    sha = git("rev-parse", "HEAD")
    stamp = time.gmtime(int(git("log", "-1", "--format=%ct", sha)))
    if git("status", "--porcelain", "--untracked-files=no"):
        parser.error("检测到未提交的改动。请先提交要打包的代码。")
    output.mkdir(parents=True, exist_ok=True)
    with tempfile.TemporaryDirectory(prefix="miaocc-build-") as tmp:
        work = Path(tmp) / "source"
        work.mkdir()
        files = extract(sha, work)
        build(work)
        version = assemble(files, work, sha, stamp)
        # Publish completed files on the same filesystem as the destination.
        with tempfile.TemporaryDirectory(dir=output) as staging:
            package = Path(staging) / PACKAGE
            digest = write_archive(files, sha, stamp, package)
            for path in (package, package.with_suffix(".zip.sha256")):
                os.replace(path, output / path.name)
        print(f"{version}  {len(files)} files  {digest}  {output / PACKAGE}")


if __name__ == "__main__":
    main()
