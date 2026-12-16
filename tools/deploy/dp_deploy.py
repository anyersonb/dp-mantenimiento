"""Deploy DP CMMS a PROD (GoDaddy cPanel) por FTPS, archivo por archivo, con respaldo y verificacion por hash.

Credenciales: ~/.webtilia-credentials/dp-ftps.env (DP_FTP_HOST/PORT/USER/PASS). Nunca se imprimen.
TLS: el cert es *.prod.phx3.secureserver.net -> se conecta a la IP y se valida contra ese nombre (sin -k).

Uso:
  python dp_deploy.py probe                        # lista dp-app/, dp-app/public y public_html (solo lectura)
  python dp_deploy.py plan BASE NEW                # archivos a subir (git diff BASE..NEW) y si PROD == BASE (drift)
  python dp_deploy.py push BASE NEW                # respaldo PROD -> C:/laragon/www/_rollbacks/dp-<NEW>-<fecha>, sube, verifica hash
  python dp_deploy.py rollback DIR                 # vuelve a subir los archivos respaldados en DIR
  python dp_deploy.py get RUTA_REMOTA DESTINO      # baja un archivo (ej. dp-app/.env para revisar)
  python dp_deploy.py run ACCION [ACCION...]       # sube runner temporal con token, ejecuta y lo BORRA siempre
        acciones: status (migrate:status, pendientes), migrate (migrate --force), views (view:clear), opcache
  No sube docs/, tests/, tools/, qa/. `--only PREFIJO` sube solo esa carpeta (ej. --only database/ para migrar antes del codigo).
  Si PROD ya tiene la version nueva de un archivo, lo salta (permite subir en 2 tandas).
Reglas: aborta si el diff tiene borrados o si PROD difiere de BASE (salvo --force). Sube a .up_tmp y renombra (atomico).
"""
import ftplib, hashlib, io, os, socket, ssl, subprocess, sys, datetime

REPO = r"C:\Users\anyer\dp-mantenimiento"
REMOTE_ROOT = "dp-app"
CERT_NAME = "dp.prod.phx3.secureserver.net"
ENV = os.path.expanduser(r"~/.webtilia-credentials/dp-ftps.env")
RB_ROOT = r"C:\laragon\www\_rollbacks"


def creds():
    d = {}
    for l in open(ENV, encoding="utf-8"):
        if "=" in l and not l.lstrip().startswith("#"):
            k, v = l.strip().split("=", 1); d[k] = v.strip().strip('"').strip("'")
    return d


class ReuseFTPS(ftplib.FTP_TLS):
    """Canal de datos reutilizando la sesion TLS del de control (muchos servidores lo exigen)."""
    def ntransfercmd(self, cmd, rest=None):
        conn, size = ftplib.FTP.ntransfercmd(self, cmd, rest)
        if self._prot_p:
            conn = self.context.wrap_socket(conn, server_hostname=self.host, session=self.sock.session)
        return conn, size


def connect():
    c = creds()
    ip = socket.gethostbyname(c["DP_FTP_HOST"])
    ctx = ssl.create_default_context()
    f = ReuseFTPS(context=ctx, timeout=60)
    f.connect(ip, int(c.get("DP_FTP_PORT", 21)))
    f.host = CERT_NAME  # validar el cert contra el nombre del wildcard
    f.auth(); f.prot_p()
    f.login(c["DP_FTP_USER"], c["DP_FTP_PASS"])
    f.set_pasv(True)
    return f


def remote_bytes(f, path):
    buf = io.BytesIO()
    try:
        f.retrbinary(f"RETR {path}", buf.write)
    except ftplib.error_perm as e:
        if str(e).startswith("550"):
            return None
        raise
    return buf.getvalue()


def git(*a):
    return subprocess.run(["git", "-C", REPO, *a], capture_output=True, check=True).stdout


def sha(b):
    return hashlib.sha256(b).hexdigest()[:16] if b is not None else None


def diff(base, new):
    out = git("diff", "--name-status", "--no-renames", f"{base}..{new}").decode().splitlines()
    rows = [l.split("\t", 1) for l in out if l.strip()]
    skip = ("docs/", "tests/", "tools/", "qa/", ".github/")
    dels = [p for s, p in rows if s.startswith("D") and not p.startswith(skip)]
    files = [p for s, p in rows if not s.startswith("D") and not p.startswith(skip)]
    return files, dels


def ensure_dirs(f, path):
    parts = path.split("/")[:-1]; cur = ""
    for p in parts:
        cur = f"{cur}/{p}" if cur else p
        try:
            f.mkd(cur)
        except ftplib.error_perm:
            pass


def only_filter(files):
    if "--only" in sys.argv:
        pre = sys.argv[sys.argv.index("--only") + 1]
        return [p for p in files if p.startswith(pre)]
    return files


def plan(base, new, f):
    files, dels = diff(base, new)
    files = only_filter(files)
    print(f"{len(files)} archivos a subir, {len(dels)} borrados en el diff {base}..{new}")
    drift = []; skip_done = []
    for p in files:
        try:
            at_base = git("show", f"{base}:{p}")
        except subprocess.CalledProcessError:
            at_base = None  # archivo nuevo
        prod = remote_bytes(f, f"{REMOTE_ROOT}/{p}")
        if prod is not None and sha(prod) == sha(git("show", f"{new}:{p}")):
            print(f"  YA   {p}  (PROD ya tiene la version nueva, se salta)"); skip_done.append(p); continue
        same = sha(prod) == sha(at_base)
        print(f"  {'OK   ' if same else 'DRIFT'} {p}  prod={sha(prod)} base={sha(at_base)}")
        if not same:
            drift.append(p)
    for p in dels:
        print(f"  BORRADO (no se aplica solo) {p}")
    return [p for p in files if p not in skip_done], dels, drift


def push(base, new):
    force = "--force" in sys.argv
    f = connect()
    files, dels, drift = plan(base, new, f)
    if dels and not force:
        sys.exit("ABORTO: hay borrados en el diff; revisar a mano (--force para seguir sin borrarlos)")
    if drift and not force:
        sys.exit("ABORTO: PROD no coincide con BASE en esos archivos (alguien subio algo). Revisar antes (--force).")
    rb = os.path.join(RB_ROOT, f"dp-{new[:8]}-{datetime.datetime.now():%Y%m%d-%H%M}")
    for p in files:
        prod = remote_bytes(f, f"{REMOTE_ROOT}/{p}")
        if prod is not None:
            dst = os.path.join(rb, p.replace("/", os.sep)); os.makedirs(os.path.dirname(dst), exist_ok=True)
            open(dst, "wb").write(prod)
    open(os.path.join(rb, "_manifest.txt") if os.path.isdir(rb) else os.path.join(RB_ROOT, f"dp-{new[:8]}-manifest.txt"), "w").write(
        f"base={base}\nnew={new}\n" + "\n".join(files))
    print("respaldo en", rb)
    bad = []
    for p in files:
        data = git("show", f"{new}:{p}")
        rp = f"{REMOTE_ROOT}/{p}"
        ensure_dirs(f, rp)
        f.storbinary(f"STOR {rp}.up_tmp", io.BytesIO(data))
        try:
            f.delete(rp)
        except ftplib.error_perm:
            pass
        f.rename(f"{rp}.up_tmp", rp)
        ok = sha(remote_bytes(f, rp)) == sha(data)
        print(f"  {'OK ' if ok else 'MAL'} {p}")
        if not ok:
            bad.append(p)
    f.quit()
    if bad:
        sys.exit(f"HASH DISTINTO en {bad}: correr rollback {rb}")
    print("SUBIDA OK y verificada por hash. Respaldo:", rb)


def rollback(d):
    f = connect()
    for root, _, names in os.walk(d):
        for n in names:
            if n.startswith("_manifest"):
                continue
            lp = os.path.join(root, n); rel = os.path.relpath(lp, d).replace(os.sep, "/")
            data = open(lp, "rb").read(); rp = f"{REMOTE_ROOT}/{rel}"
            f.storbinary(f"STOR {rp}.up_tmp", io.BytesIO(data))
            try:
                f.delete(rp)
            except ftplib.error_perm:
                pass
            f.rename(f"{rp}.up_tmp", rp)
            print("  restaurado", rel, "OK" if sha(remote_bytes(f, rp)) == sha(data) else "MAL")
    f.quit()


RUNNER_PHP = r"""<?php
// Runner temporal DP (dp_deploy.py). Se borra al terminar. Token de un solo uso.
if (!hash_equals('__TOKEN__', (string)($_GET['t'] ?? ''))) { http_response_code(404); exit; }
header('Content-Type: text/plain; charset=utf-8');
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$k = $app->make(Illuminate\Contracts\Console\Kernel::class); $k->bootstrap();
$a = (string)($_GET['a'] ?? '');
$map = ['status' => ['migrate:status', ['--pending' => true]], 'migrate' => ['migrate', ['--force' => true]], 'views' => ['view:clear', []]];
if ($a === 'opcache') { echo function_exists('opcache_reset') ? (opcache_reset() ? "opcache_reset OK\n" : "opcache_reset FALSO\n") : "sin opcache\n"; exit; }
if (!isset($map[$a])) { echo "accion?\n"; exit; }
$code = Illuminate\Support\Facades\Artisan::call($map[$a][0], $map[$a][1]);
echo "exit=$code\n", Illuminate\Support\Facades\Artisan::output();
"""
APP_URL = "https://app.dpdevelopment.com"


def run_actions(actions):
    import secrets, urllib.request
    tok = secrets.token_hex(24); name = f"_rt_{secrets.token_hex(6)}.php"; rp = f"{REMOTE_ROOT}/public/{name}"
    f = connect()
    f.storbinary(f"STOR {rp}", io.BytesIO(RUNNER_PHP.replace("__TOKEN__", tok).encode()))
    f.quit()
    try:
        for a in actions:
            with urllib.request.urlopen(f"{APP_URL}/{name}?t={tok}&a={a}", timeout=180) as r:
                print(f"== {a}:\n" + r.read().decode("utf-8", "replace"))
    finally:
        f = connect()
        try:
            f.delete(rp)
        finally:
            f.quit()
        try:
            urllib.request.urlopen(f"{APP_URL}/{name}?t={tok}&a=status", timeout=30); print("!! el runner sigue respondiendo")
        except Exception as e:
            print("runner borrado (ya no responde:", getattr(e, "code", e), ")")


def main():
    cmd = sys.argv[1] if len(sys.argv) > 1 else "probe"
    if cmd == "probe":
        f = connect()
        for d in ("", REMOTE_ROOT, f"{REMOTE_ROOT}/public", "public_html"):
            try:
                print(f"== {d or '/'}:", sorted(f.nlst(d or "."))[:60])
            except ftplib.error_perm as e:
                print(f"== {d}: {e}")
        f.quit()
    elif cmd == "plan":
        f = connect(); plan(sys.argv[2], sys.argv[3], f); f.quit()
    elif cmd == "push":
        push(sys.argv[2], sys.argv[3])
    elif cmd == "rollback":
        rollback(sys.argv[2])
    elif cmd == "get":
        f = connect(); data = remote_bytes(f, sys.argv[2]); f.quit()
        open(sys.argv[3], "wb").write(data or b""); print("bajado", len(data or b""), "bytes")
    elif cmd == "run":
        run_actions(sys.argv[2:])
    else:
        sys.exit(__doc__)


if __name__ == "__main__":
    main()
