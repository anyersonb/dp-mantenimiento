"""SOLO LECTURA: vuelca tablas de PROD (maquinas, categorias, attachments) a JSON. Env DP_USER/DP_PASS, argv[1]=outdir"""
import json, os, sys
from playwright.sync_api import sync_playwright
BASE=os.environ.get("DP_BASE","https://app.dpdevelopment.com"); out=sys.argv[1]
def scrape(pg,url,tag):
    pg.goto(url); pg.wait_for_timeout(7000)
    pg.evaluate("""()=>{const s=[...document.querySelectorAll('select')].find(x=>[...x.options].some(o=>o.value==='all')&&x.offsetParent);if(s){s.value=s.options[s.options.length-1].value;s.dispatchEvent(new Event('change',{bubbles:true}));}}""")
    pg.wait_for_timeout(10000)
    # pagina completa si hay selector
    rows=[]
    while True:
        hdr=pg.eval_on_selector_all("table thead th","e=>e.map(x=>x.innerText.trim())")
        for tr in pg.query_selector_all("table tbody tr"):
            rows.append([c.inner_text().strip().replace("\n"," | ") for c in tr.query_selector_all("td")])
        nxt=pg.query_selector("a[rel=next]:visible, button[rel=next]:visible")
        if not nxt: break
        nxt.click(); pg.wait_for_timeout(4000)
    json.dump({"hdr":hdr,"rows":rows},open(f"{out}/{tag}.json","w"),ensure_ascii=False,indent=1)
    print(tag,len(rows))
with sync_playwright() as p:
    b=p.chromium.launch(channel="chrome",headless=True); pg=b.new_page(viewport={"width":2200,"height":1000})
    pg.goto(BASE+"/admin/login"); pg.fill('input[type="email"]',os.environ["DP_USER"]); pg.fill('input[type="password"]',os.environ["DP_PASS"]); pg.click("button[type=submit]")
    pg.wait_for_url(lambda u:"login" not in u,timeout=60000)
    for tag,path in [("machines","/admin/machines"),("categories","/admin/machine-categories"),("fleet_attachments","/admin/fleet-attachments"),("workorders","/admin/work-orders"),("alerts","/admin/alerts")]:
        scrape(pg,BASE+path,tag)
    b.close()
