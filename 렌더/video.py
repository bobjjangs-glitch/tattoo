"""완성된 장면으로 영상과 대표 사진을 만든다: python video.py [이름 ...]"""
import os, sys, subprocess, imageio_ffmpeg
from PIL import Image
from encode import grade, H, DST
FLOW, MIX = 'minterpolate=fps=24:mi_mode=mci:me_mode=bidir', 'minterpolate=fps=24:mi_mode=blend'
# 이름: (장면들, 장면 속도, 사이 프레임, 끝 멈춤 장수, 너비, 화질, 대표 사진 순번)
JOBS = {
    'soda/hero': (['soda-lemon-hero'], 12, FLOW, 0, 1600, 23, 0), 'cup/hero': (['cup-latte-hero'], 14, FLOW, 0, 1600, 23, 0), 'letter/hero': (['letter-hero'], 24, None, 24, 1600, 23, 0), 'house/hero': (['house-hero'], 9, MIX, 10, 1600, 23, -1),
    'soda/preview': (['soda-lemon', 'soda-pome', 'soda-lime'], 24, None, 0, 1280, 25, 0), 'cup/preview': (['cup-latte'], 20, None, 12, 1280, 25, 45), 'letter/preview': (['letter'], 24, None, 30, 1280, 25, -1), 'house/preview': (['house'], 20, None, 14, 1280, 25, 108),
    'more/ribbon': (['ribbon'], 15, FLOW, 0, 1280, 25, 0), 'more/silk': (['silk'], 24, None, 0, 960, 25, 0),
}
for job in sys.argv[1:] or JOBS:
    sets, fps, between, hold, w, crf, cover = JOBS[job]; files = [(os.path.join(H, 'out', n, f), n) for n in sets for f in sorted(os.listdir(os.path.join(H, 'out', n))) if f.endswith('.png')]
    read = lambda f: (lambda im: im.resize((w, round(im.height * w / im.width / 2) * 2), Image.LANCZOS))(grade(Image.open(f[0]).convert('RGB'), f[1])); first = read(files[0]); out = os.path.join(DST, *job.split('/')); os.makedirs(os.path.dirname(out), exist_ok=True); read(files[cover]).save(out.replace('preview', 'poster') + '.jpg', quality=84, optimize=True, progressive=True)
    p = subprocess.Popen([imageio_ffmpeg.get_ffmpeg_exe(), '-v', 'error', '-y', '-f', 'rawvideo', '-pix_fmt', 'rgb24', '-s', f'{first.width}x{first.height}', '-r', str(fps), '-i', '-', '-vf', ','.join(x for x in (between, 'scale=out_color_matrix=bt709:out_range=tv,format=yuv420p') if x), '-colorspace', 'bt709', '-color_primaries', 'bt709', '-color_trc', 'bt709', '-c:v', 'libx264', '-crf', str(crf), '-preset', 'slow', '-movflags', '+faststart', out + '.mp4'], stdin=subprocess.PIPE)
    for f in files: last = read(f).tobytes(); p.stdin.write(last)
    for _ in range(hold): p.stdin.write(last)
    p.stdin.close(); p.wait(); print(job, len(files), os.path.getsize(out + '.mp4') // 1024, 'KB', flush=True)
