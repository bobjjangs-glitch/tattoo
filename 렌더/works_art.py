"""커피·탄산수·주택 그림과 영상을 웹용으로 바꾼다.  python works_art.py <원본 폴더> <3d 폴더> [작품]
영상이 아직 없으면 시작 그림과 끝 그림을 겹쳐 같은 이름의 임시 장면을 만든다."""
import shutil, subprocess, sys, tempfile
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
from PIL import Image
try: import imageio_ffmpeg; FF = imageio_ffmpeg.get_ffmpeg_exe()
except ImportError: FF = shutil.which('ffmpeg')
src, base = map(Path, sys.argv[1:3]); only = sys.argv[3:]
X264 = ['-an', '-c:v', 'libx264', '-preset', 'slow', '-pix_fmt', 'yuv420p', '-movflags', '+faststart']
FPS, TALL = 12, 3 / 4

# films: 스크롤 필름 (영상, 시작 그림, 끝 그림, 휴대폰에서 볼 가로 중심 시작→끝) / clips: 누르면 재생되는 영상 / hero: 홈 첫 화면 (영상, 배속)
WORKS = {
    'cup': dict(films=[('v-c1', 'c1', 'c2', .655, .655), ('v-c2', 'c2', 'c3', .655, .655), ('v-c3', 'c3', 'c4', .655, .635)],
                stills=['c4', 'c-black', 'c-crema', 'c-roast', 'c-beans'], focus={'c4': .635, 'c-black': .635, 'c-crema': .635, 'c-roast': .72, 'c-beans': .5}, hero=[('v-c1', 1.5), ('v-c2', 1.5)], poster='c3'),
    'soda': dict(clips=[('v-lemon', 's0-lemon', 's-lemon'), ('v-pome', 's0-pome', 's-pome'), ('v-lime', 's0-lime', 's-lime')],
                 stills=['s-lemon', 's-pome', 's-lime', 's0-lemon', 's0-pome', 's0-lime', 's-open', 'crate-empty', 'crate-lemon', 'crate-pome', 'crate-lime'],
                 focus={**dict.fromkeys(['s-lemon', 's-pome', 's-lime'], .61), 's-open': .74}, hero=[('v-lemon', 1)], poster='s-lemon'),
    'house': dict(films=[('v-h1', 'h1', 'h2', .6, .6), ('v-h2', 'h2', 'h3', .6, .5), ('v-h3', 'h3', 'h4', .5, .5)],
                  stills=['h4', 'h4-sun', 'h4-dusk', 'h4-night', 'h-site', 'h-east', 'h-mid', 'h-west'], focus={**dict.fromkeys(['h4', 'h4-sun', 'h4-dusk', 'h4-night'], .5), 'h-site': .42, 'h-east': .68, 'h-mid': .52, 'h-west': .66}, hero=[('v-h1', 1.2)], poster='h2'),
}

def ff(*args): subprocess.run([FF, '-v', 'error', '-y', *map(str, args)], check=True)
def tall(image, focus):
    w = round(image.height * TALL); x = min(max(round(image.width * focus - w / 2), 0), image.width - w); return image.crop((x, 0, x + w, image.height))
def still(name): return Image.open(src / f'{name}.png').convert('RGB')
def frames(clip, a, b, work):
    if (src / f'{clip}.mp4').exists():
        ff('-i', src / f'{clip}.mp4', '-vf', f'fps={FPS}', '-frames:v', 5 * FPS, '-q:v', 2, work / f'{clip}-%03d.jpg'); return [Image.open(p) for p in sorted(work.glob(f'{clip}-*.jpg'))]
    print('임시 장면', clip); one, two = (still(n).resize((1920, 1080), Image.LANCZOS) for n in (a, b)); return [Image.blend(one, two, i / (5 * FPS - 1)) for i in range(5 * FPS)]

for work, plan in WORKS.items():
    if only and work not in only: continue
    out = base / work / 'a'
    for sub in ('film', 'film-tall'): (out / sub).mkdir(parents=True, exist_ok=True)
    with tempfile.TemporaryDirectory() as tmp, ThreadPoolExecutor() as pool:
        n = 0
        def save(image, focus, i):
            image.resize((1600, 900), Image.LANCZOS).save(out / f'film/{i:03d}.webp', quality=62, method=5); tall(image, focus).save(out / f'film-tall/{i:03d}.webp', quality=62, method=5)
        for clip, a, b, f0, f1 in plan.get('films', []):
            shots = frames(clip, a, b, Path(tmp)); list(pool.map(lambda k: save(shots[k], f0 + (f1 - f0) * k / (len(shots) - 1), n + k), range(len(shots)))); n += len(shots)
        def picture(name):
            if not (src / f'{name}.png').exists(): return print('없음', name)
            image = still(name); wide = image.resize((1920, round(image.height * 1920 / image.width)), Image.LANCZOS); wide.save(out / f'{name}.webp', quality=80, method=6)
            if name in plan['focus']: (still(name + '9') if (src / f'{name}9.png').exists() else tall(image, plan['focus'][name])).resize((1080, 1440), Image.LANCZOS).save(out / f'{name}-tall.webp', quality=80, method=6)
        list(pool.map(picture, plan['stills']))
    if not plan.get('films'): shutil.rmtree(out / 'film'); shutil.rmtree(out / 'film-tall')
    for clip, *_ in plan.get('clips', []):
        if (src / f'{clip}.mp4').exists(): ff('-i', src / f'{clip}.mp4', '-crf', 23, *X264, out / f'{clip}.mp4'); ff('-i', src / f'{clip}.mp4', '-vf', f'crop=ih*{TALL}:ih:iw*.61-ow/2:0', '-crf', 24, *X264, out / f'{clip}-tall.mp4')
    clips = [(src / f'{c}.mp4', speed) for c, speed in plan['hero']]
    if all(c.exists() for c, _ in clips):   # 홈 첫 화면과 작품 목록에 쓰는 짧은 영상
        cut = ';'.join(f'[{i}]crop=1728:1080,setpts=PTS/{s},fps=30[v{i}]' for i, (_, s) in enumerate(clips)) + ';' + ''.join(f'[v{i}]' for i in range(len(clips))) + f'concat=n={len(clips)}'
        inputs = [x for c, _ in clips for x in ('-i', c)]
        for name, tail, crf in (('hero', 'scale=1600:1000', 25), ('preview', 'scale=1120:700,tpad=stop_mode=clone:stop_duration=1', 28)): ff(*inputs, '-filter_complex', f'{cut},{tail}', '-crf', crf, *X264, base / work / f'{name}.mp4')
        ff('-i', base / work / 'hero.mp4', '-frames:v', 1, '-q:v', 4, base / work / 'hero.jpg')
    poster = still(plan['poster']); poster.resize((1422, 800), Image.LANCZOS).crop((71, 0, 1351, 800)).save(base / work / 'poster.jpg', quality=88)
    print(work, n, '장', sum(f.stat().st_size for f in out.rglob('*') if f.is_file()) // 1048576, 'MB')
