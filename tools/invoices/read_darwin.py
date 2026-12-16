import imaplib, email, sys, os
from email.header import decode_header, make_header
env={}
for l in open(os.path.expanduser('~/.webtilia-credentials/gmail-imap.env'),encoding='utf-8'):
    if '=' in l: k,v=l.strip().split('=',1); env[k]=v.strip().strip('"')
M=imaplib.IMAP4_SSL('imap.gmail.com'); M.login(env['GMAIL_USER'],env['GMAIL_APP_PASSWORD'])
typ,boxes=M.list(); allbox=None
for b in boxes:
    s=b.decode()
    if '\\All' in s: allbox=s.split(' "/" ')[-1]
M.select(allbox,readonly=True)
ids=[]
for q in ['FROM "darwin@dpdevelopment.com"','FROM "Dherreiros@proton.me"']:
    t,d=M.search(None,q); ids+=d[0].split()
ids=sorted(set(ids),key=int)
print('total',len(ids))
# get dates of last 5
items=[]
for i in ids[-8:]:
    t,d=M.fetch(i,'(INTERNALDATE BODY.PEEK[HEADER.FIELDS (SUBJECT DATE FROM)])')
    print(i.decode(), d[0][1].decode(errors='replace').replace('\r\n',' | '))
last=ids[-1]
t,d=M.fetch(last,'(BODY.PEEK[])'); msg=email.message_from_bytes(d[0][1])
print('=====', str(make_header(decode_header(msg['Subject'] or ''))), msg['Date'], msg['From'], 'To:',msg['To'],'Cc:',msg['Cc'])
out=sys.argv[1]
for part in msg.walk():
    fn=part.get_filename()
    if fn:
        fn=str(make_header(decode_header(fn)))
        p=os.path.join(out,fn); open(p,'wb').write(part.get_payload(decode=True)); print('ADJUNTO',p)
    elif part.get_content_type()=='text/plain':
        print(part.get_payload(decode=True).decode(part.get_content_charset() or 'utf-8',errors='replace')[:6000])
M.logout()
