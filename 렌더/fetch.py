# Poly Haven(CC0) 자료 받기: python fetch.py 종류:이름[:해상도] ...
import json,sys,os,urllib.request as u
from concurrent.futures import ThreadPoolExecutor as P
def get(url,path=None):
    r=u.urlopen(u.Request(url,headers={'User-Agent':'asset-fetch'}),timeout=60).read()
    if path: os.makedirs(os.path.dirname(path),exist_ok=True); open(path,'wb').write(r)
    return r
def one(spec):
    kind,name,res=(spec.split(':')+['2k'])[:3]; d=json.loads(get(f'https://api.polyhaven.com/files/{name}')); jobs=[]
    if kind=='h': jobs.append((d['hdri'][res]['hdr']['url'],f'assets/{name}.hdr'))
    if kind=='t':
        for k,o in (('Diffuse','diff'),('Rough','rough'),('nor_gl','nor'),('Displacement','disp')):
            if k in d: jobs.append((d[k][res]['jpg']['url'],f'assets/{name}/{o}.jpg'))
    if kind=='m':
        g=d['gltf'][res]['gltf']; jobs.append((g['url'],f'assets/{name}/{name}.gltf')); jobs+=[(v['url'],f'assets/{name}/{k}') for k,v in g['include'].items()]
    jobs=[j for j in jobs if not os.path.exists(j[1])]
    list(P(6).map(lambda j:get(*j),jobs)); return name,len(jobs)
if __name__=='__main__': print(list(P(4).map(one,sys.argv[1:])))
