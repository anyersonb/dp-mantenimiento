"""Lee TODOS los correos de DP (Darwin/Xavier/dominio) desde una fecha. Solo lectura (BODY.PEEK).
Uso: python -I -u read_all_dp.py 12-Dec-2026 DIR_ADJUNTOS"""
import imaplib, email, sys, os, re
from email.header import decode_header, make_header
since, out = sys.argv[1], sys.argv[2]
env={}
for l in open(os.path.expanduser('~/.webtilia-credentials/gmail-imap.env'),encoding='utf-8'):
    if '=' in l: k,v=l.strip().split('=',1); env[k]=v.strip().strip('"')
dec=lambda v:str(make_header(decode_header(v or '')))
M=imaplib.IMAP4_SSL('imap.gmail.com'); M.login(env['GMAIL_USER'],env['GMAIL_APP_PASSWORD'].replace(' ',''))
box=next(b.decode().split(' "/" ')[-1] for b in M.list()[1] if '\\All' in b.decode())
M.select(box,readonly=True)
ids=set()
for w in ['dpdevelopment.com','Dherreiros@proton.me','xcamacho09@gmail.com']:
    for f in ('FROM','TO'):
        ids|=set(M.search(None,f'{f} "{w}" SINCE {since}')[1][0].split())
for i in sorted(ids,key=int):
    m=email.message_from_bytes(M.fetch(i,'(BODY.PEEK[])')[1][0][1])
    print(f"\n===== [{i.decode()}] {m['Date']} | {dec(m['From'])} -> {dec(m['To'])} | {dec(m['Subject'])}")
    for p in m.walk():
        fn=p.get_filename()
        if fn:
            fn=re.sub(r'[^\w.\- ]','_',dec(fn)); d=os.path.join(out,i.decode()); os.makedirs(d,exist_ok=True)
            b=p.get_payload(decode=True) or b''; q=os.path.join(d,fn); open(q,'wb').write(b); print('ADJUNTO',len(b),q)
        elif p.get_content_type()=='text/plain':
            print(p.get_payload(decode=True).decode(p.get_content_charset() or 'utf-8',errors='replace')[:5000])
M.logout()
