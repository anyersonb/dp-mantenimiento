"""16-dic: Darwin (WhatsApp 15-dic): INFO-TMP-02 = PW010, INFO-TMP-03 = MS013, INFO-TMP-04 = MS012 -> fuera del sistema.
Su ficha tecnica ya se copio a esas maquinas (8 y 9-dic). Papelera = borrado suave, reversible; solo si la ficha tiene 0 OT.
Uso (DP_USER/DP_PASS): sin flags = DRY-RUN solo lectura; --apply escribe. Estado: runs/2026-12-16/trash_state.json"""
import os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import machine_update_1210 as m10
m10.mu.RUN = os.path.join(m10.mu.HERE, "runs", "2026-12-16")
m10.mu.STATE = os.path.join(m10.mu.RUN, "trash_state.json")
m10.mc.STATE = os.path.join(m10.mu.RUN, "trash_categories_state.json")
m10.STEPS = []; m10.mc.NEW_CATS = []; m10.mc.MOVES = []
m10.TRASH = [dict(key=f"{c}_papelera", code=c) for c in ("INFO-TMP-02", "INFO-TMP-03", "INFO-TMP-04")]
if __name__ == "__main__":
    m10.main()
