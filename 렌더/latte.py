# 우유를 한 방울씩 밀어 넣는 실제 라테아트 원리로 표면 무늬를 계산한다
import numpy as np
from PIL import Image, ImageFilter
N = 2048; y, x = np.mgrid[0:N, 0:N].astype(np.float64); X = (x / N - .5) * 2; Y = (y / N - .5) * 2; rng = np.random.default_rng(3)
def noise(o=5, base=4, seed=0):
    r = np.random.default_rng(seed); out = np.zeros((N, N)); a = 1
    for k in range(o): g = r.random((base * 2 ** k + 2,) * 2); out += a * np.asarray(Image.fromarray(g.astype(np.float32)).resize((N, N), Image.BICUBIC)); a *= .5
    out -= out.min(); return out / out.max()
def art(milk):
    px = X + (noise(5, 4, 1) - .5) * .11; py = Y + (noise(5, 4, 2) - .5) * .11; val = np.full((N, N), np.nan)
    if milk:
        cut = np.exp(-(px / .035) ** 2) * .3 * (py > -.75); py = py + cut * np.clip((py + .75) * 2, 0, 1)   # 마지막에 가운데를 가른다
        j = np.random.default_rng(11); u = lambda k: j.uniform(-k, k); ops = []   # 튤립: 부을 때마다 폭과 위치가 조금씩 다르다
        for i in range(5): cy = .5 - .15 * i; w = .3 - .022 * i; ops += [((u(.018), cy + u(.012)), w + u(.012), 1), ((u(.02), cy - .02 + u(.01)), w * (.62 + u(.06)), 0), ((u(.014), cy - .035), w * (.5 + u(.05)), 1)]
        ops += [((.01, -.36), .17, 1)]
        for c, r, v in reversed(ops):
            dx, dy = px - c[0], (py - c[1]) * 1.25; d2 = dx * dx + dy * dy; hit = np.isnan(val) & (d2 < r * r); val[hit] = v; k = np.sqrt(np.clip(1 - r * r / np.maximum(d2, 1e-6), 0, 1)); px = np.where(hit, px, c[0] + dx * k); py = np.where(hit, py, c[1] + dy * k / 1.25)
    val = np.nan_to_num(val); v = np.asarray(Image.fromarray((val * 255).astype(np.uint8)).filter(ImageFilter.GaussianBlur(9)), dtype=float) / 255; v = np.clip(v * 1.12 - .22 * noise(6, 9, 8) * (1 - np.abs(2 * v - 1)) - .1 * noise(7, 14, 9), 0, 1) ** 1.15
    R = np.hypot(X, Y); f = noise(7, 6, 4); g = noise(6, 40, 5); crema = np.array([[116, 58, 20], [176, 104, 44]]) if milk else np.array([[92, 42, 12], [196, 122, 46]])
    base = crema[0] + (crema[1] - crema[0]) * (f * .75 + g * .25)[..., None]; base *= (1 - .5 * np.clip((R - .72) / .28, 0, 1) ** 1.5)[..., None]
    foam = np.array([247, 233, 208]) * (1 - .07 * g)[..., None]; im = base * (1 - v[..., None]) + foam * v[..., None]
    b = np.zeros((N, N)); m = 900 if milk else 2600   # 잔거품
    for _ in range(m):
        a = rng.uniform(0, 6.283); q = np.sqrt(rng.uniform(0, 1)); q = q if rng.random() < .4 else rng.uniform(.86, .985); cx, cy = int((q * np.cos(a) + 1) * N / 2), int((q * np.sin(a) + 1) * N / 2); r = int(rng.exponential(2.2) + 2); s = r + 2; ya, yb, xa, xb = max(cy - s, 0), min(cy + s, N), max(cx - s, 0), min(cx + s, N); d = np.hypot(x[ya:yb, xa:xb] - cx, y[ya:yb, xa:xb] - cy); b[ya:yb, xa:xb] = np.maximum(b[ya:yb, xa:xb], np.exp(-((d - r) / 1.1) ** 2))
    im = im * (1 - .28 * b)[..., None] + 30 * b[..., None]; return Image.fromarray(np.clip(im, 0, 255).astype(np.uint8))
art(True).save('assets/latte.png'); art(False).save('assets/crema.png')
