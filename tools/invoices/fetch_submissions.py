"""Baja (SOLO LECTURA, FTPS) las fotos de la bandeja "Facturas recibidas". fetch_submissions.py DIR ID [ID...]; sin ID, lista."""
import os, sys
sys.path.insert(0, os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "deploy"))
import dp_deploy as d
out, ids = sys.argv[1], sys.argv[2:]
f = d.connect()
for base in ("dp-app/storage/app/private", "dp-app/storage/app"):
    try: names = f.nlst(base)
    except Exception as e: print(base, e); continue
    print(base, [n.split("/")[-1] for n in names])
    for sub in ("invoice-submissions", "invoice_submissions"):
        try: dirs = f.nlst(f"{base}/{sub}")
        except Exception: continue
        print(sub, sorted(n.split("/")[-1] for n in dirs)[-40:])
        for i in ids:
            for n in f.nlst(f"{base}/{sub}/{i}"):
                fn = n.split("/")[-1]
                if fn in (".", ".."): continue
                b = d.remote_bytes(f, f"{base}/{sub}/{i}/{fn}")
                os.makedirs(f"{out}/sub{i}", exist_ok=True); open(f"{out}/sub{i}/{fn}", "wb").write(b); print("OK", i, fn, len(b))
f.quit()
