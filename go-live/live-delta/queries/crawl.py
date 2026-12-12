import re,sys,urllib.request,urllib.parse,concurrent.futures as cf,json,html,ssl
BASE=sys.argv[1].rstrip('/'); host=urllib.parse.urlparse(BASE).netloc
UA={'User-Agent':'Mozilla/5.0 (X11; Linux x86_64) WPCG-linkcheck/1.0'}
ctx=ssl.create_default_context()
def get(u,method='GET',timeout=20):
    try:
        r=urllib.request.urlopen(urllib.request.Request(u,headers=UA,method=method),timeout=timeout,context=ctx)
        return r.status,(r.read().decode('utf-8','replace') if method=='GET' else '')
    except urllib.error.HTTPError as e: return e.code,''
    except Exception as e: return 'ERR '+type(e).__name__,''
def locs(u):
    s,b=get(u); return [x.strip() for x in re.findall(r'<loc>\s*(?:<!\[CDATA\[)?([^<\]]+)',b)]
pages=[]; todo=[BASE+'/sitemap.xml']; seen=set()
while todo:
    u=html.unescape(todo.pop())
    if u in seen: continue
    seen.add(u)
    for l in locs(u):
        l=html.unescape(l)
        (todo if l.endswith('.xml') else pages).append(l)
pages=sorted(set(pages)); print('pages in sitemap',len(pages),file=sys.stderr)
links={}  # link -> set(pages)
pstat={}
def scan(p):
    s,b=get(p); out=set()
    for m in re.finditer(r'<(?:a|link)\b[^>]*\bhref=["\']([^"\'#]+)',b):
        h=html.unescape(m.group(1)).strip()
        if h.startswith(('mailto:','tel:','javascript:','data:')): continue
        out.add(urllib.parse.urljoin(p,h))
    for m in re.finditer(r'<img\b[^>]*\bsrc=["\']([^"\']+)',b):
        out.add(urllib.parse.urljoin(p,html.unescape(m.group(1))))
    return p,s,out
with cf.ThreadPoolExecutor(4) as ex:
    for p,s,out in ex.map(scan,pages):
        pstat[p]=s
        for l in out:
            if '/wp-json/' in l or 'xmlrpc' in l or '/feed' in l or 'wp-content/litespeed' in l or '/wp-includes/' in l or ('/wp-content/plugins/' in l or '/wp-content/themes/' in l): continue
            links.setdefault(l.split('#')[0],set()).add(p)
print('unique links',len(links),file=sys.stderr)
def chk(l):
    s,_=get(l,'HEAD',15)
    if s in (403,405,'ERR HTTPError') or (isinstance(s,int) and s>=400): s2,_=get(l,'GET',20); s=s2
    return l,s
res={}
with cf.ThreadPoolExecutor(4) as ex:
    for l,s in ex.map(chk,sorted(links)): res[l]=s
bad={l:s for l,s in res.items() if not (isinstance(s,int) and s<400)}
json.dump({'pages':pstat,'bad':{l:[s,sorted(links[l])[:5],len(links[l])] for l,s in bad.items()}},open('result_'+host+'.json','w'),indent=1)
print('bad pages:',{p:s for p,s in pstat.items() if s!=200})
for l,(s) in sorted(bad.items(),key=lambda x:str(x[1])): print(s,l[:150],'| on',len(links[l]),'pages e.g.',sorted(links[l])[0][len(BASE):][:60])
