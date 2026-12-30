"""청첩장 그림·영상을 웹용으로 바꾼다.  python letter_art.py <원본 폴더> <저장 폴더>"""
import subprocess, sys, shutil
from pathlib import Path
from PIL import Image
try: import imageio_ffmpeg; FF = imageio_ffmpeg.get_ffmpeg_exe()
except ImportError: FF = shutil.which('ffmpeg')
src, out = map(Path, sys.argv[1:3]); out.mkdir(parents=True, exist_ok=True)

STILLS = {  # 저장 이름: (원본, 가로 폭)
    'wrap9': ('wrap9', 1080), 'wrap16': ('wrap16b', 1920), 'hero9': ('hero-b', 1080), 'hero16': ('hero16', 1920), 'letter9': ('letter9', 1080), 'letter16': ('letter16', 1920),
    'sea9': ('sea9', 1080), 'sea16': ('sea16c', 1920), 'night9': ('night9', 1080), 'night16': ('night16b', 1920), 'dusk9': ('dusk9', 1080), 'dusk16': ('dusk16', 1920),
    'reply9': ('reply9', 1080), 'reply16': ('reply16', 1920), 'story1': ('story1', 1200), 'story2': ('story2', 1200), 'story3': ('story3', 1200), 'story1w': ('story1w', 1920), 'story2w': ('story2w', 1920), 'story3w': ('story3w', 1920), 'map': ('map9', 1300),
    'wall': ('wall', 2800), 'branch': ('branch', 1000), 'juice': ('o-juice', 640), 'arch': ('o-arch', 640), 'noodle': ('o-noodle', 640), 'basket': ('o-basket', 640),
}
for name, (origin, width) in STILLS.items():
    if not (src / f'{origin}.png').exists(): print('없음', origin); continue
    image = Image.open(src / f'{origin}.png'); keep = name in ('wall', 'branch', 'juice', 'arch', 'noodle', 'basket')
    image = image.convert('RGBA' if keep else 'RGB')
    if keep: image = image.crop(image.getchannel('A').point(lambda a: 255 * (a > 12)).getbbox())
    width = min(width, image.width); image.resize((width, round(image.height * width / image.width)), Image.LANCZOS).save(out / f'{name}.webp', quality=80, method=6)
Image.open(src / 'hero16.png').convert('RGB').resize((1422, 800)).crop((71, 0, 1351, 800)).save(out.parent / 'poster.jpg', quality=88)

X264 = ['-an', '-c:v', 'libx264', '-preset', 'slow', '-pix_fmt', 'yuv420p', '-movflags', '+faststart']
def ff(*args): subprocess.run([FF, '-v', 'error', '-y', *map(str, args)], check=True)
for tail, opening in (('9', 'v-open9'), ('16', 'v-open16b')):
    clip = lambda name: src / f'{name}.mp4'
    if clip(opening).exists():
        ff('-ss', .5, '-i', clip(opening), '-ss', .25, '-i', clip('v-in' + tail), '-filter_complex', '[0]trim=0:4.2,setpts=PTS-STARTPTS[a];[1]setpts=(PTS-STARTPTS)/1.25[b];[a][b]concat=n=2,fps=30[v]', '-map', '[v]', '-crf', 25, *X264, out / f'film{tail}.mp4')
        ff('-i', clip(opening), '-vf', 'reverse,setpts=PTS/1.5,fps=30', '-crf', 27, *X264, out / f'send{tail}.mp4')
    for name in ('loop', 'dusk'):
        if clip(f'v-{name}{tail}').exists(): ff('-i', clip(f'v-{name}{tail}'), '-crf', 27, *X264, out / f'{name}{tail}.mp4')
if (out / 'film16.mp4').exists():   # 첫 화면과 작품 목록에 쓰는 짧은 영상
    ff('-i', out / 'film16.mp4', '-vf', 'crop=1728:1080,scale=1600:1000,setpts=PTS/1.45,fps=30', '-crf', 26, *X264, out.parent / 'hero.mp4')
    ff('-i', out / 'film16.mp4', '-vf', 'crop=1728:1080,scale=1120:700,tpad=stop_mode=clone:stop_duration=1', '-crf', 28, *X264, out.parent / 'preview.mp4')
    ff('-i', out / 'film16.mp4', '-frames:v', 1, '-vf', 'crop=1728:1080,scale=1600:1000', '-q:v', 4, out.parent / 'hero.jpg')
for f in sorted(out.iterdir()): print(f.name, f.stat().st_size // 1024, 'KB')
