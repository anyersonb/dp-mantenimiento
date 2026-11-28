"""Descarga adjuntos de facturas enviadas por Darwin (Gmail, IMAP solo lectura).

Credenciales en ~/.webtilia-credentials/gmail-imap.env (GMAIL_USER, GMAIL_APP_PASSWORD).
Uso:  python -I fetch_darwin_invoices.py [--since 01-Oct-2026] [--out DIR] [--sender TEXT]
Guarda en OUT/<CODIGO>/<archivo>, CODIGO sacado del asunto ("Invoice EX-016" -> EX016).
Nunca marca como leído (BODY.PEEK) ni borra nada.
"""
import argparse
import email
import imaplib
import json
import re
from email.header import decode_header, make_header
from pathlib import Path

VAULT = Path.home() / ".webtilia-credentials" / "gmail-imap.env"


def load_creds():
    data = {}
    for line in VAULT.read_text(encoding="utf-8").splitlines():
        if "=" in line:
            k, v = line.split("=", 1)
            data[k.strip()] = v.strip().replace(" ", "") if k.strip() == "GMAIL_APP_PASSWORD" else v.strip()
    if not data.get("GMAIL_USER") or not data.get("GMAIL_APP_PASSWORD"):
        raise SystemExit(f"Falta GMAIL_USER o GMAIL_APP_PASSWORD en {VAULT}")
    return data["GMAIL_USER"], data["GMAIL_APP_PASSWORD"]


def dec(value):
    return str(make_header(decode_header(value or "")))


def code_from_subject(subject):
    m = re.search(r"invoice\s*(.+)$", subject, re.I)
    raw = m.group(1).strip() if m else subject
    slug = re.sub(r"[^A-Za-z0-9]+", "_", raw).strip("_")
    norm = re.fullmatch(r"([A-Za-z]{2,4})[-_ ]?(\d{2,4})", raw.strip())
    return (norm.group(1).upper() + norm.group(2)) if norm else (slug or "SIN_CODIGO")


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--since", default="01-Oct-2026")
    ap.add_argument("--sender", default="Darwin")
    ap.add_argument("--out", default=str(Path.home() / "dp-invoices"))
    args = ap.parse_args()

    user, pwd = load_creds()
    out = Path(args.out)
    out.mkdir(parents=True, exist_ok=True)

    imap = imaplib.IMAP4_SSL("imap.gmail.com")
    imap.login(user, pwd)
    # El nombre de "All Mail" depende del idioma de la cuenta: buscarlo por el flag \All.
    all_box = '"[Gmail]/All Mail"'
    for raw in imap.list()[1]:
        line = raw.decode("utf-8", "replace")
        if "\\All" in line:
            all_box = '"' + line.rsplit(' "/" ', 1)[-1].strip().strip('"') + '"'
            break
    typ, _ = imap.select(all_box, readonly=True)
    if typ != "OK":
        raise SystemExit(f"No se pudo abrir {all_box}")
    query = f'(FROM "{args.sender}" SUBJECT "Invoice" SINCE {args.since})'
    typ, data = imap.search(None, query)
    ids = data[0].split() if typ == "OK" else []

    manifest = []
    for mid in ids:
        typ, msg_data = imap.fetch(mid, "(BODY.PEEK[])")
        msg = email.message_from_bytes(msg_data[0][1])
        subject = dec(msg.get("Subject"))
        code = code_from_subject(subject)
        files = []
        for part in msg.walk():
            fname = part.get_filename()
            if not fname or part.get_content_maintype() == "multipart":
                continue
            fname = re.sub(r"[^\w.\-]", "_", dec(fname))
            dest = out / code / fname
            dest.parent.mkdir(parents=True, exist_ok=True)
            payload = part.get_payload(decode=True) or b""
            if not dest.exists():
                dest.write_bytes(payload)
            files.append({"file": str(dest), "bytes": len(payload)})
        manifest.append({"code": code, "subject": subject, "date": msg.get("Date"), "files": files})

    imap.logout()
    (out / "manifest.json").write_text(json.dumps(manifest, indent=2, ensure_ascii=False), encoding="utf-8")
    for m in manifest:
        print(f"{m['code']:<14} {len(m['files'])} adj  | {m['date']} | {m['subject']}")
    print(f"\n{len(manifest)} correos -> {out}")


if __name__ == "__main__":
    main()
