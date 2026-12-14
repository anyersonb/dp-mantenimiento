"""Categorias DP (14-dic-2026): quitar "Unclassified"/"Por clasificar" y "Other"/"Otro" (pedido Darwin por WhatsApp 9-dic).
Solo manda a la PAPELERA (soft delete, se puede restaurar) una categoria que tenga 0 maquinas.
Si tiene maquinas (hoy "Other" tiene TF005, esperando a Darwin), la lista y NO la toca.

Uso (env DP_USER / DP_PASS):
  python machine_categories_1214.py            # DRY-RUN: solo lectura, muestra que haria
  python machine_categories_1214.py --apply    # manda a la papelera las vacias y verifica que ya no aparezcan
"""
import os, re, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))  # -I no agrega la carpeta del script
import machine_update_1209 as mu
from playwright.sync_api import sync_playwright

DRY = mu.DRY
# (busqueda en la tabla = nombre guardado o traducido, nombres aceptados en la celda)
TARGETS = [("clasificar", ("Unclassified", "Por clasificar")),
           ("Unclassified", ("Unclassified", "Por clasificar")),
           ("Other", ("Other", "Otro")),
           ("Otro", ("Other", "Otro"))]


def find_rows(pg, search, names):
    pg.goto(f"{mu.BASE}/admin/machine-categories?tableSearch={search}")
    pg.wait_for_timeout(5000)
    out = []
    for tr in pg.locator("tbody tr").all():
        cells = [c.strip() for c in tr.locator("td").all_inner_texts()]
        if not any(c.lower() in [n.lower() for n in names] for c in cells):
            continue
        href = None
        a = tr.locator('a[href*="/machine-categories/"]')
        for i in range(a.count()):
            h = a.nth(i).get_attribute("href") or ""
            if re.search(r"/machine-categories/\d+/edit", h):
                href = h; break
        nums = [c for c in cells if re.fullmatch(r"\d+", c)]
        out.append(dict(cells=cells, href=href, count=int(nums[-1]) if nums else None))
    return out


def machines_in(pg, cat_id):
    """Doble chequeo: maquinas (activas o inactivas, no en papelera) con esa categoria, por el filtro del listado."""
    pg.goto(f"{mu.BASE}/admin/machines?tableFilters[machine_category_id][value]={cat_id}&tableRecordsPerPage=all")
    pg.wait_for_timeout(7000)
    rows = [re.sub(r"\s+", " ", t).strip() for t in pg.locator("tbody tr").all_inner_texts()]
    return [r for r in rows if r and not re.search(r"no (machines|records|registros)|sin ", r, re.I)]


def main():
    seen = set()
    with sync_playwright() as p:
        b = p.chromium.launch(channel="chrome", headless=True)
        try:
            pg = b.new_page(viewport={"width": 1600, "height": 1000})
            mu.login(pg)
            print("MODO:", "DRY-RUN (solo lectura)" if DRY else "APPLY")
            for search, names in TARGETS:
                for r in find_rows(pg, search, names):
                    if not r["href"] or r["href"] in seen:
                        continue
                    seen.add(r["href"])
                    cid = re.search(r"/machine-categories/(\d+)/edit", r["href"]).group(1)
                    ms = machines_in(pg, cid)
                    print(f"[cat {cid}] {r['cells']} conteo_tabla={r['count']} maquinas_filtro={len(ms)}")
                    for m in ms[:10]:
                        print("    -", m[:120])
                    if r["count"] != 0 or ms:
                        print("    tiene maquinas -> NO se toca (esperando reasignar)"); continue
                    print("    vacia -> papelera")
                    if DRY:
                        continue
                    pg.goto(r["href"]); pg.wait_for_timeout(5000)
                    pg.locator("header button, .fi-header button").filter(
                        has_text=re.compile(r"^\s*(Delete|Borrar|Eliminar)\s*$", re.I)).first.click()
                    pg.wait_for_timeout(1500)
                    modal = pg.locator('div[x-ref="modalContainer"]').filter(has=pg.locator("button")).last
                    modal.get_by_role("button", name=re.compile(
                        r"(send to trash|enviar a la papelera|^\s*(confirm|delete|eliminar|borrar|confirmar)\s*$)", re.I)).first.click()
                    pg.wait_for_timeout(4000)
                    again = [x for x in find_rows(pg, search, names) if x["href"] == r["href"]]
                    if again:
                        raise RuntimeError(f"cat {cid}: sigue en el listado despues de borrar")
                    print("    OK: ya no aparece en el listado (esta en la papelera)")
            if not seen:
                print("No se encontro ninguna categoria Unclassified/Other (ya no existen)")
        finally:
            b.close()
    print("FIN")


if __name__ == "__main__":
    main()
