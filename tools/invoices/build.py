"""Construye data.json (OT a cargar) desde las lecturas verificadas."""
import json, os

I = "C:/Users/anyer/dp-invoices/"
SP = I + "scanned_pages/"

def L(pn, desc, qty, cost):
    return {"part_number": pn, "description": desc, "qty": qty, "unit_cost": cost}

def wo(key, code, typ, date, vendor, doc, sub, tax, tot, lines, files, extra=""):
    kind = "Packing slip" if "slip" in doc.lower() else "Invoice"
    desc = (f"{kind} {vendor} {doc.replace('packing slip ', '')} ({date}), PO {code}. "
            f"Parts ${sub:,.2f} + sales tax ${tax:,.2f} = total ${tot:,.2f}. {extra}"
            f"Loaded 2026-11-23 from invoices forwarded by Darwin Herrera.").replace("  ", " ")
    s = round(sum(l["qty"] * l["unit_cost"] for l in lines), 2)
    assert abs(s - sub) < 0.011, (key, s, sub)
    return {"key": key, "machine_code": code, "type": typ, "date": date, "description": desc,
            "lines": lines, "files": files}

P, C = "preventive", "corrective"
D = []
# ---- noviembre (leidas en sesion)
D.append(wo("EX012-14S014822", "EX012", P, "2026-11-11", "Kelly Tractor", "packing slips 14PS012406.1/012408.1/012409.1 (SO 14S014822)",
    167.81, 11.73, 179.54,
    [L("3276618", "Filter As", 1, 46.00), L("3639402", "Filter", 1, 51.07),
     L("4794131", "Element-Sep (2 shipped, 1 returned on slip 012408.1)", 1, 42.67), L("3608960", "Element Fuel", 1, 28.07)],
    [I+"EX012/processed-DED20BDB-F3FF-4532-9CC0-BF81E25EB4E8.jpeg", I+"EX012/processed-3EEB2760-2FF0-41E6-983D-E223B5AD6902.jpeg",
     I+"EX012/processed-31AB8B05-8B1E-4F8E-9B04-9033750202EC.jpeg"],
    "Net of return (-$45.66). "))
D.append(wo("EX027-11PS071941", "EX027", P, "2026-11-19", "Kelly Tractor", "packing slip 11PS071941.1", 88.10, 5.72, 93.82,
    [L("5234987", "Element-Sep", 1, 51.89), L("5095694", "Element-Fuel", 1, 36.21)],
    [I+"EX027/processed-AFC3043D-CDB3-4817-BD3C-0244C682FA93.jpeg"]))
D.append(wo("TP059-5083-124559", "TP059", C, "2026-11-20", "O'Reilly Auto Parts", "#5083-124559", 59.98, 3.90, 63.88,
    [L("38405P", "Steering wheel cover", 1, 19.99), L("79924", "Floor mats", 1, 39.99)],
    [I+"TP059/processed-A7095D44-79C2-432F-BCE0-E116C1B01ECF.jpeg"]))
D.append(wo("TP059-139554424", "TP059", C, "2026-11-23", "FleetPride", "#139554424", 89.00, 6.23, 95.23,
    [L("EL652160", "2/16 jacketed parallel primary wire (sold per ft)", 100, 0.89)],
    [I+"TP059/processed-187BC295-201B-4570-9021-AC70E8AE0D25.jpeg"]))
D.append(wo("EX016-14S014446", "EX016", C, "2026-11-03", "Kelly Tractor", "packing slips 14PS012182.1/012191.1 (SO 14S014446)",
    24.74, 1.73, 26.47,
    [L("2304011", "Plug As-Conn", 1, 7.54), L("2784164", "Socket (20 G", 4, 4.30)],
    [I+"EX016/processed-A28292E7-6830-4A0B-8034-D002D4151F12.jpeg", I+"EX016/processed-F42E592E-8094-47AB-B8A3-912A2EF4145F.jpeg"]))
D.append(wo("LD032-1448647", "LD032", P, "2026-10-29", "Dobbs Equipment (John Deere)", "#1448647", 33.79, 2.36, 36.15,
    [L("AT359416", "Air Filter", 1, 16.61), L("AT441536", "Air Filter Element", 1, 17.18)],
    [I+"LD032/processed-7C56D249-DF51-428E-94F9-DE1F43E1F47A.jpeg"], "JD 333G PIN 1T0333GMVPF445749, 1992 h. "))
D.append(wo("LD020-S05028559", "LD020", C, "2026-11-05", "Linder Industrial Machinery", "#S05028559-1", 440.24, 28.62, 468.86,
    [L("1400936H1", "Black/Gray paint 1 gal", 1, 127.69), L("423-925-4271", "Lock assy", 1, 312.55)],
    [I+"DL020/processed-0F576053-7D9A-495B-83F2-6C7B87083FDC.jpeg"], "Email subject said DL-020; invoice PO says LD020. "))
D.append(wo("LD012-P156640", "LD012", C, "2026-11-02", "Industrial Hose & Hydraulics", "#P156640 (job 9242)", 1465.56, 102.58, 1568.14,
    [L("YC99000T", "Cylinder repair job 9242: disassemble, clean, inspect 2 cylinders, new seals, test 1500 PSI", 2, 732.78)],
    [I+"LD012/processed-B9FDCFB9-7331-488F-8D69-2EEC0955ECC0.jpeg"], "Tax $102.58 handwritten on shipping paper. "))
D.append(wo("LD031-7881537", "LD031", P, "2026-11-06", "Case Power & Equipment", "#7881537-000", 96.24, 6.26, 102.50,
    [L("92807473", "CASE fuel filter", 1, 39.42), L("92129321", "CASE fuel filter", 1, 56.82)],
    [I+"LD031/processed-D295F8BA-D3FB-463D-9DDB-96FEE977B671.jpeg"]))
D.append(wo("TD007-26P190311", "TD007", C, "2026-11-03", "The Peterbilt Store", "#26P190311", 19.98, 1.40, 21.38,
    [L("EBP24X30R", "Rubber mudflap 24x30", 2, 9.99)],
    [I+"TD007/processed-79FE485A-B496-46CF-9D84-3A13A951EA9B.jpeg"]))
D.append(wo("BOBCAT60-P00761", "BOBCAT 60 SWEEPER as an attachment", C, "2026-10-29", "Bobcat of Broward", "#P00761", 352.91, 24.71, 377.62,
    [L("6805367", "Edge, cutting bolt-on 60\"", 1, 242.61), L("39C1032", "Bolt", 10, 7.63), L("85D10", "Nut", 10, 3.40)],
    [I+"bobcat60/processed-D1034D98-AA88-4C9D-A48C-CD338235CECD.jpeg"]))
D.append(wo("TP042-8167185364", "TP042", C, "2026-10-29", "Airgas", "delivery order #8167185364", 150.59, 10.54, 161.13,
    [L("NI 20", "Nitrogen industrial size 20 (gas)", 1, 20.00), L("CY-NI 20", "Nitrogen cylinder size 20", 1, 128.76),
     L("ENERGY", "Energy charge", 1, 1.83)],
    [I+"TP042/processed-EB0D4A44-9F60-4330-BA36-5B499765FD55.jpeg"], "Cash sale, TP-042 handwritten. "))
D.append(wo("TP042-NAPA-20261103", "TP042", C, "2026-11-03", "Performance NAPA", "(invoice # covered by card slip)", 84.56, 5.92, 90.48,
    [L("05088", "Non-chlorinated brake cleaner", 12, 4.99), L("360-1120", "Disposable gloves", 1, 21.69), L("75130", "Shop towels", 1, 2.99)],
    [I+"TP042/processed-EA886156-E7BE-4BF2-B613-5EC5F2C003D1.jpeg", I+"TP042/processed-9807E3C4-7F19-4777-8E0E-6DD57AADE6B0.jpeg"],
    "Billed to Trucker's Associate Inc on the invoice; paid Amex 1146, TP-042 handwritten. "))
D.append(wo("TP042-5083-124558", "TP042", C, "2026-11-20", "O'Reilly Auto Parts", "#5083-124558", 68.05, 4.42, 72.47,
    [L("SPC2250", "Brake pads (2020 Chevrolet Silverado)", 1, 56.60), L("20320", "Brake sensor F/R", 1, 11.45)],
    [I+"_xcamacho/TP042/processed-E44FB216-9938-4639-BCC9-0A65466E6735.jpeg"]))
# ---- tanda 28-oct (lote A)
D.append(wo("BT002-14PS011497", "BT002", P, "2026-10-09", "Kelly Tractor", "packing slip 14PS011497.1", 134.79, 9.44, 144.23,
    [L("3664622", "Service Kt-M", 1, 134.79)],
    [I+"unit_BT002/processed-AF5CED25-9331-4E72-B2E3-435ED688C44D.jpeg", I+"unit_BT002/processed-86135969-FA0B-4CF4-9EBE-ADC9E1B896A5.jpeg",
     I+"unit_BT002/processed-C0B3E05D-45BA-4DF4-B499-9D7FCAAAEB7D.jpeg"]))
D.append(wo("EX010-14PS011442", "EX010", C, "2026-10-07", "Kelly Tractor", "packing slip 14PS011442.1", 89.71, 6.28, 95.99,
    [L("5900198", "Paint-Yellow", 1, 89.71)], [I+"unit_EX010/processed-2FF90692-8A4B-434C-B572-8C32A02E4212.jpeg"]))
D.append(wo("LD025-14PS011568", "LD025", C, "2026-10-12", "Kelly Tractor", "packing slip 14PS011568.1", 995.06, 69.65, 1064.71,
    [L("5L3979", "Vee Belt", 1, 21.23), L("3979953", "Alternator A", 1, 973.83)],
    [I+"unit_LD_025/processed-2B1B43A4-3492-4AB6-8008-B74F54B57A2F.jpeg"], "Alternator is returnable; a core credit may follow. "))
D.append(wo("LD025-14PS011646", "LD025", C, "2026-10-14", "Kelly Tractor", "packing slip 14PS011646.1", 494.06, 34.59, 528.65,
    [L("5705681", "Hose As", 1, 239.74), L("5705682", "Hose As", 1, 247.78), L("5K9090", "Seal O Ring", 2, 1.72), L("6V9746", "Seal-O-Ring", 2, 1.55)],
    [I+"unit_LD025/processed-4E3FE0B7-3610-4548-9B2F-21145BAE86DC.jpeg"]))
D.append(wo("PJ002-14PS011477", "PJ002", P, "2026-10-08", "Kelly Tractor", "packing slip 14PS011477.1", 134.79, 9.44, 144.23,
    [L("3664622", "Service Kt-M", 1, 134.79)],
    [I+"unit_PJ_002/processed-8D6A2901-B49C-4F79-8A15-13141450FB25.jpeg", I+"unit_PJ_002/processed-1754DF7C-675B-45FB-9CBD-60243A9C6D0C.jpeg",
     I+"unit_PJ_002/processed-320A5DF5-FEF8-4DFE-93A2-A82DB498AF49.jpeg"]))
D.append(wo("PW007-XA202052147", "PW007", P, "2026-10-08", "Rechtien International Trucks", "#XA202052147:01", 510.79, 35.76, 546.55,
    [L("29542824", "Filter-oil, suction, welded", 1, 35.16), L("29549684", "Gasket - pan, oil", 1, 60.80),
     L("29539579", "Filter-oil, control, main", 1, 14.85), L("FLTATF668G", "Fleetrite automatic transmission fluid", 5, 36.99),
     L("LF3970", "Oil filter full-flow spin-on", 1, 18.16), L("FF63054NN", "Fleetguard fuel filter element", 1, 54.97),
     L("2517298C1", "Air filter", 1, 111.77), L("4070948C1", "Air filter, cabin", 1, 30.13)],
    [I+"unit_PW007/processed-C82D3C53-3193-4F9E-9707-A3329E92945C.jpeg", I+"unit_PW007/processed-8D741B65-6AFC-461F-9F3E-A2888FA44478.jpeg"]))
D.append(wo("TF006-P00294", "TF006", P, "2026-10-02", "Bobcat of Broward", "#P00294", 99.96, 7.00, 106.96,
    [L("6989171", "Kit, grease fit BL2000", 1, 99.96)],
    [I+"unit_TF006/processed-50CEA59E-C31B-45B8-B2CD-60D95AC6F40A.jpeg"], "PO printed as TF0006. "))
D.append(wo("TF006-3984911", "TF006", C, "2026-10-09", "Hydraulic Supply Co", "#3984911", 182.94, 12.81, 195.75,
    [L("99000248", "1-1/4in green fuel nozzle splash guard", 1, 6.54), L("A1045-100", "1in fuel transfer hose swivel", 1, 53.96),
     L("A2111-100", "1in green auto shut-off diesel fuel nozzle", 1, 122.44)],
    [I+"unit_TF_006/processed-1319DE6A-3168-47DA-AEA6-843975FFF15A.jpeg", I+"unit_TF_006/processed-F4A581A8-5FC4-476F-9674-6681D20377AA.jpeg"]))
D.append(wo("TT003-138342013", "TT003", C, "2026-10-08", "FleetPride", "#138342013", 78.99, 5.53, 84.52,
    [L("370 54233", "STT lamp, yellow, LED, side turn", 1, 78.99)], [I+"unit_TT003/processed-DE490031-65B2-4CA4-B986-6DDB63EB248F.jpeg"]))
D.append(wo("TW007-XA203046868", "TW007", C, "2026-10-20", "Rechtien International Trucks", "#XA203046868:01", 280.29, 18.02, 298.31,
    [L("FS1098", "Fleetguard fuel filter element", 1, 79.95), L("MWB31900VL", "Battery grp 31 900CCA", 2, 98.67),
     L("ENVFL", "Battery environmental fee FL", 2, 1.50)],
    [I+"unit_TW007/processed-D8C2DA19-0CFE-47EB-A92F-52B1F43355DB.jpeg"], "Core charge +$60 offset by core return -$60. "))
D.append(wo("TW009-14PS011648", "TW009", P, "2026-10-14", "Kelly Tractor", "packing slip 14PS011648.1", 45.40, 3.17, 48.57,
    [L("5153973", "CAT DEO-ULS 15W-40 gal", 2, 22.70)], [I+"unit_TW009/processed-E6B56501-3295-4880-919F-FEE230A95EF1.jpeg"]))
D.append(wo("BOBCAT60-P00341", "BOBCAT 60 SWEEPER as an attachment", P, "2026-10-06", "Bobcat of Broward", "#P00341", 1074.94, 75.25, 1150.19,
    [L("6989142", "Bristle, poly/wire 21 3/8\" convoluted", 30, 34.17), L("6648797", "Brush, poly", 2, 24.92)],
    [I+"unit_bobcat_60/processed-AE3A4476-62F2-4A57-8670-69FB267B4AFA.jpeg"]))
D.append(wo("VAC002-138341650", "VAC002", C, "2026-10-08", "FleetPride", "#138341650", 37.98, 2.66, 40.64,
    [L("GT-2424X", "24x24x3/8 rubber mud flap", 2, 18.99)], [I+"unit_vac002/processed-4687B222-7831-40D1-BBDA-9A8DFA39C6EF.jpeg"]))
# ---- lote B
D.append(wo("TT004-982604", "TT004", C, "2026-10-21", "Mako Hose & Rubber", "#982604", 283.26, 18.42, 301.68,
    [L("B-6105-12", "Breco wing nut male 12", 3, 39.10), L("B-6125-12", "Breco wing nut female 12", 3, 55.32)],
    [I+"TT004/processed-EC4D5A59-ABD6-4884-914C-0EBC6873534A.jpeg"]))
D.append(wo("TT004-982605", "TT004", C, "2026-10-21", "Mako Hose & Rubber", "#982605", 44.48, 2.89, 47.37,
    [L("GC81042", "Lock N Lube grease coupler XL", 1, 44.48)], [I+"TT004/processed-B7CFDC6F-7610-4A36-9F3F-BAD6046754F9.jpeg"]))
D.append(wo("TD008-138788589", "TD008", C, "2026-10-26", "FleetPride", "#138788589", 91.97, 6.44, 98.41,
    [L("TGL34SBR", "Steel latch assembly for tailgate latch", 2, 41.99), L("TGL3410HDW", "Forged steel tailgate latch bracket", 1, 7.99)],
    [I+"TD008/processed-C9C7EC44-8A1E-4E35-B5F6-ACB380A7FA7D.jpeg"]))
D.append(wo("LD019-1447033", "LD019", C, "2026-10-27", "Dobbs Equipment (John Deere)", "#1447033", 891.25, 62.39, 953.64,
    [L("SE502563", "Alternator reman", 1, 891.25)],
    [I+"LD019/processed-8C9D375A-D32D-4B3F-AE90-E9E8F4B6FD3F.jpeg", I+"LD019/processed-AF64962E-569E-4E65-9F5D-3E8DA9AE0364.jpeg",
     I+"LD019/processed-75460D86-DF19-446C-8BF9-6A7D6C0DB078.jpeg"],
    "Original #1446911 was fully credited by #1447010 and re-billed as #1447033 (net one alternator). "))
D.append(wo("RL008-14PS011679", "RL008", P, "2026-10-15", "Kelly Tractor", "packing slip 14PS011679.1", 134.79, 9.44, 144.23,
    [L("3664622", "Service Kt-M", 1, 134.79)], [I+"RL008/processed-D1DA8B02-59EA-4FBD-AAF6-7B2A566AD254.jpeg"]))
D.append(wo("LD024-S05028254", "LD024", C, "2026-09-10", "Linder Industrial Machinery", "#S05028254-1", 751.63, 48.86, 800.49,
    [L("AN51500-11180", "Motor ass'y", 1, 704.67), L("424-06-23230", "Bulb H4/70W 24V", 2, 23.48)],
    ["C:/Users/anyer/Downloads/LD024-91126.pdf"]))
D.append(wo("TT004-11PS066950", "TT004", P, "2026-10-09", "Kelly Tractor", "packing slip 11PS066950.1", 95.46, 6.21, 101.67,
    [L("1R0716", "Filter A", 1, 33.33), L("1R0749", "Filter As Fu", 1, 27.86), L("1752949", "Filter A", 1, 34.27)], [SP+"p09.jpg"]))
D.append(wo("TT004-138475805", "TT004", P, "2026-10-14", "FleetPride", "#138475805", 134.99, 8.78, 143.77,
    [L("PA2493", "Filter, air element", 1, 99.03), L("BT389-10", "Filter, hydraulic spin-on", 1, 35.96)], [SP+"p18.jpg"]))
D.append(wo("TV004-138529692", "TV004", C, "2026-10-15", "FleetPride", "#138529692", 476.94, 31.01, 507.95,
    [L("M20384WYCL", "Ultra thin low profile 4 LED S", 6, 64.99), L("EL652160", "2/16 jacketed parallel primary wire (per ft)", 100, 0.87)], [SP+"p19.jpg"]))
D.append(wo("TF006-138577782", "TF006", C, "2026-10-17", "FleetPride", "#138577782", 164.99, 10.72, 175.71,
    [L("N100DAU12G", "1in automatic high flow nozzle", 1, 164.99)], [SP+"p22.jpg"]))
D.append(wo("TW006-138577733", "TW006", C, "2026-10-17", "FleetPride", "#138577733", 194.65, 12.66, 207.31,
    [L("HDVSTD30UC", "Std brake chamber 3030", 2, 56.04), L("BP120-6-4", "Brass adapter 3/8 x 1/4", 1, 3.59),
     L("R810019", "ASA clevis kit", 2, 22.59), L("15-7120", "Type D set coupler female plug", 1, 9.19),
     L("49442", "Blue medium strength boltlocker 24ml", 1, 22.09), L("TP260", "Teflon tape 1/2 x 260", 2, 1.26)], [SP+"p23.jpg"]))

for d in D:
    for f in d["files"]:
        assert os.path.exists(f), f
        assert os.path.getsize(f) < 10 * 1024 * 1024, f
json.dump(D, open(os.path.join(os.path.dirname(os.path.abspath(__file__)), "data.json"), "w", encoding="utf-8"), indent=1, ensure_ascii=False)
print(len(D), "OT; repuestos sin tax = $%.2f" % sum(sum(l["qty"] * l["unit_cost"] for l in d["lines"]) for d in D))
