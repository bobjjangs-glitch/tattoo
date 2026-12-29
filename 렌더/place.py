"""기존 작품에 새 사진과 영상을 넣는다 (encode.py, video.py 다음에 실행)"""
import os, shutil, subprocess, imageio_ffmpeg
from PIL import Image
from encode import grade, H, DST
S = os.path.join(os.path.dirname(DST), 'motion-series-'); OR = 'v13/sites/orbit/media/'
STILL = {'valley': (OR + 'valley.jpg', 1800), 'note': (OR + 'note.jpg', 1400), 'radio': (OR + 'radio.jpg', 1400), 'draft': (OR + 'draft.jpg', 1000), 'archive': (OR + 'archive.jpg', 1000), 'block': (OR + 'block.jpg', 1000), 'coast': ('v13/exhibits/yeonseo/media/coast.webp', 1200), 'panel': ('v14/exhibits/haeon/media/module-v2.webp', 700)}
CLIP = {'ribbon.mp4': 'v13/sites/curve/media/ribbon.mp4', 'ribbon.jpg': 'v13/sites/curve/media/ribbon-v2.webp', 'silk.jpg': 'v14/exhibits/padong/media/reel-v2.jpg'}
for n, (to, w) in STILL.items():
    im = grade(Image.open(os.path.join(H, 'out', n, '000.png')).convert('RGB'), n); im = im.resize((w, round(im.height * w / im.width)), Image.LANCZOS); os.makedirs(os.path.dirname(S + to), exist_ok=True); im.save(S + to, quality=84); print(to, os.path.getsize(S + to) // 1024, 'KB')
for n, to in CLIP.items():
    os.makedirs(os.path.dirname(S + to), exist_ok=True); src = os.path.join(DST, 'more', n)
    Image.open(src).save(S + to, quality=84) if to.endswith('webp') else shutil.copyfile(src, S + to); print(to, os.path.getsize(S + to) // 1024, 'KB')
# 파동 쇼릴: 비단, 건축, 인쇄 세 작업을 2.4초씩 잇는다 (단추가 이 시간에 맞춰 움직인다)
to = 'v14/exhibits/padong/media/reel-v2.mp4'; subprocess.run([imageio_ffmpeg.get_ffmpeg_exe(), '-v', 'error', '-y', '-i', os.path.join(DST, 'more', 'silk.mp4'), '-i', os.path.join(H, 'assets', 'reel-tail.mp4'), '-filter_complex', '[0]trim=0:2.4,setpts=PTS-STARTPTS,scale=960:720,setsar=1,format=yuv420p[a];[a][1]concat=n=2', '-c:v', 'libx264', '-crf', '23', '-preset', 'slow', '-movflags', '+faststart', S + to], check=True); print(to, os.path.getsize(S + to) // 1024, 'KB')
