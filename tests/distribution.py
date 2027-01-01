"""Inspect and exercise a freshly built ZIP in an isolated directory."""
import hashlib
import json
import os
from pathlib import Path
import stat
import subprocess
import sys
import tempfile
import zipfile

DIST = Path(sys.argv[1])
ZIP = DIST / "MiaoCCBlog-dist.zip"
SHA = subprocess.check_output(["git", "rev-parse", "HEAD"], text=True).strip()
PREFIX = f"MiaoCCBlog-{SHA[:8]}/"
PHP = os.environ.get("PHP_BINARY", "php")


def test():
    digest = hashlib.sha256(ZIP.read_bytes()).hexdigest()
    assert DIST.joinpath(ZIP.name+".sha256").read_text().strip() == digest+"  "+ZIP.name
    with tempfile.TemporaryDirectory() as temp, zipfile.ZipFile(ZIP) as archive:
        names = archive.namelist()
        assert len(set(names)) == len(names) and archive.testzip() is None
        metadata = json.loads(archive.read(PREFIX+"RELEASE.json"))
        assert metadata["commit"] == SHA and metadata["version"].endswith("-"+SHA[:8])
        assert set(names) == {PREFIX+n for n in [*metadata["files"], "RELEASE.json"]}
        for item in archive.infolist():
            assert stat.S_ISREG(item.external_attr >> 16)
            assert item.filename.startswith(PREFIX)
            path = Path(item.filename[len(PREFIX):])
            assert not path.is_absolute() and ".." not in path.parts and "\\" not in str(path)
            assert not set(path.parts).intersection({".git", ".env", ".github", "storage", "node_modules"})
            assert path.suffix not in {".sqlite", ".key", ".bak", ".log", ".pem", ".map"}
            if str(path) != "RELEASE.json":
                assert hashlib.sha256(archive.read(item)).hexdigest() == metadata["files"][str(path)]
        archive.extractall(temp)
        root = Path(temp) / PREFIX
        storage = Path(temp) / "untouched"

        def cli(command, ok=True):
            result = subprocess.run([PHP, "bin/blog", command], cwd=root, text=True,
                                    env=dict(os.environ, MIAO_STORAGE=str(storage)), capture_output=True)
            assert result.returncode == (0 if ok else 1), (command, result.stdout, result.stderr)
            assert not storage.exists()
            return result.stdout+result.stderr

        assert SHA in cli("version")
        cli("verify")
        bundle = root / "public/build/.vite/notices.txt"
        original = bundle.read_bytes()
        bundle.write_bytes(b"edited")
        assert "notices.txt" in cli("verify", False)
        bundle.unlink()
        assert "notices.txt" in cli("verify", False)
        other = Path(temp) / "elsewhere.txt"
        other.write_bytes(original)
        bundle.symlink_to(other)
        assert "notices.txt" in cli("verify", False)
        bundle.unlink()
        bundle.write_bytes(original)
        cli("verify")
        file = root / "RELEASE.json"
        metadata["files"]["app/../../elsewhere.txt"] = hashlib.sha256(original).hexdigest()
        file.write_text(json.dumps(metadata))
        assert "异常记录" in cli("verify", False)
        file.unlink()
        cli("verify", False)
        assert "没有版本清单" in cli("version")
        print("Deployment ZIP, SHA-256, inventory and negative checks passed.")


if __name__ == "__main__":
    if not __debug__:
        raise RuntimeError("This test requires Python assertions")
    test()
