"""Deploy only Finance public files; never mirror or delete server data."""
import ftplib
import io
import os
from pathlib import Path
import ssl
import urllib.request
import uuid

SITE = "https://finance.evgenyprudnikov.ru/"
ROOT = Path(__file__).resolve().parents[1]

def fetch(path):
    req = urllib.request.Request(SITE + path, headers={"Cache-Control": "no-cache"})
    with urllib.request.urlopen(req, timeout=20) as res:
        if not res.geturl().startswith(SITE):
            raise RuntimeError("Unexpected redirect outside the Finance site")
        return res.read(10 * 1024 * 1024)

def upload(ftp, name, data):
    ftp.storbinary("STOR " + name, io.BytesIO(data))

def main():
    host, user, password = (os.environ.get(k, "") for k in ("FTP_SERVER", "FTP_USERNAME", "FTP_PASSWORD"))
    if not all((host, user, password)):
        raise RuntimeError("FTP repository secrets are missing")
    files = [p for p in (ROOT / "src").glob("*") if p.is_file() and p.suffix in (".mjs", ".css")]
    files += [p for p in (ROOT / "assets").glob("*") if p.is_file() and p.suffix in (".svg", ".png", ".ico", ".webp")]
    files += [ROOT / "index.html"]
    with ftplib.FTP_TLS(context=ssl.create_default_context(), timeout=30) as ftp:
        ftp.connect(host, 21)
        ftp.auth()  # No cleartext fallback; certificate is verified before login.
        ftp.login(user, password)
        ftp.prot_p()
        ftp.set_pasv(True)
        ftp.cwd("/")
        probe = "finance-deploy-check-" + uuid.uuid4().hex + ".txt"
        marker = uuid.uuid4().hex.encode("ascii")
        upload(ftp, probe, marker)
        try:
            if fetch(probe) != marker:
                raise RuntimeError("FTP directory does not match the Finance HTTPS document root")
        finally:
            ftp.delete(probe)
        for folder in ("src", "assets"):
            try:
                ftp.mkd(folder)
            except ftplib.error_perm:
                ftp.cwd(folder)
                ftp.cwd("/")
        for p in files:  # index.html last
            name = p.relative_to(ROOT).as_posix()
            upload(ftp, name, p.read_bytes())
        print("Finance public files uploaded; no existing data or other files deleted.")
    for p in files:
        name = p.relative_to(ROOT).as_posix()
        if fetch(name + "?deploy=" + uuid.uuid4().hex) != p.read_bytes():
            raise RuntimeError("Published file differs: " + name)
    if fetch("?deploy=" + uuid.uuid4().hex) != (ROOT / "index.html").read_bytes():
        raise RuntimeError("Finance index.html is uploaded, but the root URL serves a different page; check the default index file")
    print("Finance HTTPS site verified.")

if __name__ == "__main__":
    main()
