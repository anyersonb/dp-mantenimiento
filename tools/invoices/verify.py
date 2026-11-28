import json, os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import loader
from playwright.sync_api import sync_playwright
state = json.load(open(loader.STATE))
keys = sys.argv[1:] or list(state)
out = {}
with sync_playwright() as p:
    b = p.chromium.launch(channel="chrome", headless=True)
    pg = b.new_context(viewport={"width": 1440, "height": 1000}).new_page()
    loader.login(pg)
    for k in keys:
        st = state[k]
        pg.goto(st["url"]); pg.wait_for_timeout(3000)
        cost = pg.input_value('input[id="data.parts_cost"]')
        loader.open_tab(pg, "parts used|partes usadas")
        parts = pg.eval_on_selector_all(".fi-ta-table tbody tr", "els=>els.map(e=>e.innerText.replace(/\s+/g,' ').trim())")
        loader.open_tab(pg, "photos|fotos")
        files = pg.eval_on_selector_all(".fi-ta-table tbody tr", "els=>els.map(e=>e.innerText.replace(/\s+/g,' ').trim())")
        out[k] = {"code": st["code"], "parts_cost": cost, "parts": parts, "files": files}
        print(k, st["code"], "cost=", cost, "parts=", len(parts), "files=", len(files))
    b.close()
json.dump(out, open(os.path.join(loader.HERE, "verify_out.json"), "w"), indent=1)
