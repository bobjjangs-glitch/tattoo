"""완성된 장면을 웹용 연속 사진으로 바꾼다: python encode.py soda-lemon ... (다 그려진 것만)"""
import os, sys, numpy as np
from concurrent.futures import ThreadPoolExecutor
from PIL import Image
H = os.path.dirname(os.path.abspath(__file__)); DST = os.path.join(H, '..', '서버에-올리기', 'portfolio', '3d')
def grade(im, name):
    if 'lemon' not in name: return im
    h, s, v = (np.asarray(c, float) for c in im.convert('HSV').split()); on = np.clip((h - 8) / 10, 0, 1) * np.clip((52 - h) / 10, 0, 1); h = h + on * 8.5 * np.clip((40 - h) / 12, .25, 1); v = np.clip(v * 1.03, 0, 255)   # 주황으로 기운 빛을 레몬 노랑으로
    return Image.merge('HSV', [Image.fromarray(np.clip(c, 0, 255).astype(np.uint8)) for c in (h, s, v)]).convert('RGB')
def one(job):
    src, dst, name = job
    if not os.path.exists(dst) or os.path.getmtime(dst) < os.path.getmtime(src): grade(Image.open(src).convert('RGB'), name).save(dst, quality=80, method=5)
for name in sys.argv[1:]:
    work, _, part = name.partition('-'); src = os.path.join(H, 'out', name); dst = os.path.join(DST, {'crate': 'soda', 'ribbon': 'more', 'coast': 'more', 'valley': 'more'}.get(work, work), 'f', name if work in ('crate', 'ribbon', 'coast', 'valley') else part or 'wide'); os.makedirs(dst, exist_ok=True)
    F = sorted(f for f in os.listdir(src) if f.endswith('.png'))
    with ThreadPoolExecutor(4) as p: list(p.map(one, [(os.path.join(src, f), os.path.join(dst, f[:-3] + 'webp'), name) for f in F]))
    print(name, len(F), sum(os.path.getsize(os.path.join(dst, f)) for f in os.listdir(dst)) // 1024, 'KB')
